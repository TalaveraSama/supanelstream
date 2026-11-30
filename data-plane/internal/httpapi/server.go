// Package httpapi exposes the data-plane HTTP surface.
package httpapi

import (
	"errors"
	"net/http"
	"os"
	"path/filepath"
	"strings"
	"sync/atomic"
	"time"

	"github.com/TalaveraSama/fork-panel-core/data-plane/internal/cache"
	"github.com/TalaveraSama/fork-panel-core/data-plane/internal/token"
)

type Metrics struct {
	Requests  atomic.Uint64
	CacheHit  atomic.Uint64
	CacheMiss atomic.Uint64
	Bytes     atomic.Uint64
	Errors    atomic.Uint64
	Offline   atomic.Uint64
	PlaylistShared atomic.Uint64
}

type Server struct {
	signer      *token.Signer
	cache       *cache.Cache
	metrics     Metrics
	mux         *http.ServeMux
	offlineFile string
	started     time.Time
	heartbeats  *sessionHeartbeat
	playlists   *playlistCache
}

func New(signer *token.Signer, mediaCache *cache.Cache) *Server {
	s := &Server{signer: signer, cache: mediaCache, mux: http.NewServeMux(), started: time.Now(), playlists: newPlaylistCache()}
	s.mux.HandleFunc("GET /healthz", s.health)
	s.mux.HandleFunc("GET /readyz", s.ready)
	s.mux.HandleFunc("GET /metrics", s.metricsHandler)
	s.mux.HandleFunc("GET /v1/stats", s.stats)
	s.mux.HandleFunc("GET /v1/playlists/{grant}", s.playlist)
	s.mux.HandleFunc("GET /v1/segments/{grant}", s.segment)
	return s
}

// SetOfflineFile configures the placeholder TS served when the origin cannot
// be reached. Mirrors the observed engine behaviour: while the player still
// has buffer nothing changes, and once segments can no longer be fetched the
// placeholder keeps the session alive until the supervisor restarts ffmpeg.
func (s *Server) SetOfflineFile(path string) {
	s.offlineFile = path
}

// SetControlPlane enables session heartbeats against the control plane.
func (s *Server) SetControlPlane(baseURL string) {
	s.heartbeats = newSessionHeartbeat(baseURL)
}

func (s *Server) Handler() http.Handler {
	return s.withRequestID(s.mux)
}

func (s *Server) health(w http.ResponseWriter, _ *http.Request) {
	writeJSON(w, http.StatusOK, `{"status":"ok","service":"data-plane"}`)
}

func (s *Server) ready(w http.ResponseWriter, _ *http.Request) {
	writeJSON(w, http.StatusOK, `{"status":"ready"}`)
}

func (s *Server) metricsHandler(w http.ResponseWriter, _ *http.Request) {
	w.Header().Set("Content-Type", "text/plain; version=0.0.4")
	_, _ = w.Write([]byte(
		"# TYPE fork_panel_requests_total counter\n" +
			"fork_panel_requests_total " + uitoa(s.metrics.Requests.Load()) + "\n" +
			"# TYPE fork_panel_cache_hits_total counter\n" +
			"fork_panel_cache_hits_total " + uitoa(s.metrics.CacheHit.Load()) + "\n" +
			"# TYPE fork_panel_cache_misses_total counter\n" +
			"fork_panel_cache_misses_total " + uitoa(s.metrics.CacheMiss.Load()) + "\n" +
			"# TYPE fork_panel_bytes_total counter\n" +
			"fork_panel_bytes_total " + uitoa(s.metrics.Bytes.Load()) + "\n" +
			"# TYPE fork_panel_errors_total counter\n" +
			"fork_panel_errors_total " + uitoa(s.metrics.Errors.Load()) + "\n" +
			"# TYPE fork_panel_offline_fallbacks_total counter\n" +
			"fork_panel_offline_fallbacks_total " + uitoa(s.metrics.Offline.Load()) + "\n",
	))
}

func (s *Server) stats(w http.ResponseWriter, _ *http.Request) {
	writeJSON(w, http.StatusOK, `{"service":"data-plane","requests":`+uitoa(s.metrics.Requests.Load())+
		`,"cache_hits":`+uitoa(s.metrics.CacheHit.Load())+
		`,"cache_misses":`+uitoa(s.metrics.CacheMiss.Load())+
		`,"bytes":`+uitoa(s.metrics.Bytes.Load())+
		`,"errors":`+uitoa(s.metrics.Errors.Load())+
		`,"offline_fallbacks":`+uitoa(s.metrics.Offline.Load())+
		`,"playlist_shared":`+uitoa(s.metrics.PlaylistShared.Load())+
		`,"uptime_seconds":`+uitoa(uint64(time.Since(s.started).Seconds()))+`}`)
}

func (s *Server) segment(w http.ResponseWriter, r *http.Request) {
	s.metrics.Requests.Add(1)

	claims, err := s.signer.Verify(r.PathValue("grant"))
	if err != nil {
		s.metrics.Errors.Add(1)
		status := http.StatusUnauthorized
		if errors.Is(err, token.ErrExpired) {
			status = http.StatusGone
		}
		writeProblem(w, status, "invalid_grant", "The stream grant is invalid or expired.")
		return
	}
	s.heartbeats.touch(claims.SessionID)

	path, size, hit, err := s.cache.Get(r.Context(), claims.URL)
	if err != nil {
		if s.serveOffline(w, r) {
			return
		}
		s.metrics.Errors.Add(1)
		status := http.StatusBadGateway
		if errors.Is(err, cache.ErrHostNotAllowed) {
			status = http.StatusForbidden
		}
		writeProblem(w, status, "origin_error", "The media origin could not be read.")
		return
	}

	if hit {
		s.metrics.CacheHit.Add(1)
	} else {
		s.metrics.CacheMiss.Add(1)
	}
	s.metrics.Bytes.Add(uint64(size))

	file, err := os.Open(path)
	if err != nil {
		s.metrics.Errors.Add(1)
		writeProblem(w, http.StatusInternalServerError, "cache_error", "The cached segment is unavailable.")
		return
	}
	defer file.Close()

	info, err := file.Stat()
	if err != nil {
		s.metrics.Errors.Add(1)
		writeProblem(w, http.StatusInternalServerError, "cache_error", "The cached segment is unavailable.")
		return
	}

	w.Header().Set("Content-Type", contentTypeFor(path))
	w.Header().Set("Cache-Control", "public, max-age=60, immutable")
	w.Header().Set("X-Content-Type-Options", "nosniff")
	w.Header().Set("Accept-Ranges", "bytes")

	http.ServeContent(w, r, filepath.Base(path), info.ModTime(), file)
}

func (s *Server) withRequestID(next http.Handler) http.Handler {
	return http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		requestID := r.Header.Get("X-Request-ID")
		if requestID == "" {
			requestID = time.Now().UTC().Format("20060102T150405.000000000")
		}
		w.Header().Set("X-Request-ID", requestID)
		w.Header().Set("Access-Control-Allow-Origin", "*")
		w.Header().Set("Access-Control-Allow-Methods", "GET, OPTIONS")
		w.Header().Set("Access-Control-Allow-Headers", "Range, Content-Type")
		if r.Method == http.MethodOptions {
			w.WriteHeader(http.StatusNoContent)
			return
		}
		next.ServeHTTP(w, r)
	})
}

// serveOffline serves the configured placeholder once, reporting whether it
// did so. The response is marked so clients (and operators) can tell a
// fallback response from real origin media.
func (s *Server) serveOffline(w http.ResponseWriter, r *http.Request) bool {
	if s.offlineFile == "" {
		return false
	}

	file, err := os.Open(s.offlineFile)
	if err != nil {
		return false
	}
	defer file.Close()

	info, err := file.Stat()
	if err != nil || info.IsDir() {
		return false
	}

	s.metrics.Offline.Add(1)
	s.metrics.Bytes.Add(uint64(info.Size()))

	w.Header().Set("Content-Type", "video/mp2t")
	w.Header().Set("Cache-Control", "no-store")
	w.Header().Set("X-Offline-Fallback", "1")
	w.Header().Set("X-Content-Type-Options", "nosniff")
	w.Header().Set("Accept-Ranges", "bytes")
	http.ServeContent(w, r, filepath.Base(s.offlineFile), info.ModTime(), file)

	return true
}

func contentTypeFor(path string) string {
	switch strings.ToLower(filepath.Ext(path)) {
	case ".ts":
		return "video/mp2t"
	case ".m4s":
		return "video/iso.segment"
	case ".mp4":
		return "video/mp4"
	case ".aac":
		return "audio/aac"
	case ".vtt":
		return "text/vtt"
	default:
		return "application/octet-stream"
	}
}

func writeJSON(w http.ResponseWriter, status int, body string) {
	w.Header().Set("Content-Type", "application/json; charset=utf-8")
	w.WriteHeader(status)
	_, _ = w.Write([]byte(body))
}

func writeProblem(w http.ResponseWriter, status int, code, detail string) {
	w.Header().Set("Content-Type", "application/problem+json")
	w.WriteHeader(status)
	_, _ = w.Write([]byte(`{"type":"about:blank","title":"` + code + `","status":` + uitoa(uint64(status)) + `,"detail":"` + detail + `"}`))
}

func uitoa(v uint64) string {
	if v == 0 {
		return "0"
	}
	var buf [20]byte
	i := len(buf)
	for v > 0 {
		i--
		buf[i] = byte('0' + v%10)
		v /= 10
	}
	return string(buf[i:])
}
