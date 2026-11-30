package httpapi

import (
	"errors"
	"fmt"
	"io"
	"net/http"
	"net/url"
	"regexp"
	"strings"
	"time"

	"github.com/TalaveraSama/fork-panel-core/data-plane/internal/token"
)

var uriAttribute = regexp.MustCompile(`URI="([^"]+)"`)

func (s *Server) playlist(w http.ResponseWriter, r *http.Request) {
	s.metrics.Requests.Add(1)

	claims, err := s.signer.Verify(r.PathValue("grant"))
	if err != nil {
		s.metrics.Errors.Add(1)
		writeProblem(w, http.StatusUnauthorized, "invalid_grant", "The stream grant is invalid or expired.")
		return
	}
	s.heartbeats.touch(claims.SessionID)
	if claims.Scope != "playlist" {
		s.metrics.Errors.Add(1)
		writeProblem(w, http.StatusForbidden, "invalid_scope", "This grant is not a playlist grant.")
		return
	}

	body, shared, err := s.playlists.get(claims.URL, func() (string, error) {
		return fetchPlaylist(claims.URL)
	})
	if shared {
		s.metrics.PlaylistShared.Add(1)
	}
	if err != nil {
		s.metrics.Errors.Add(1)
		writeProblem(w, http.StatusBadGateway, "origin_error", "The playlist could not be read.")
		return
	}

	rewritten, err := s.rewritePlaylist(body, claims.URL, claims)
	if err != nil {
		s.metrics.Errors.Add(1)
		writeProblem(w, http.StatusBadGateway, "playlist_error", "The playlist could not be rewritten.")
		return
	}

	w.Header().Set("Content-Type", "application/vnd.apple.mpegurl")
	w.Header().Set("Cache-Control", "no-cache, no-store")
	w.Header().Set("X-Content-Type-Options", "nosniff")
	_, _ = w.Write([]byte(rewritten))
}

func (s *Server) rewritePlaylist(body, playlistURL string, parent token.Claims) (string, error) {
	base, err := url.Parse(playlistURL)
	if err != nil {
		return "", err
	}

	isMaster := strings.Contains(body, "#EXT-X-STREAM-INF")
	var out strings.Builder

	for _, line := range strings.Split(strings.ReplaceAll(body, "\r\n", "\n"), "\n") {
		trimmed := strings.TrimSpace(line)
		if trimmed == "" {
			out.WriteString(line)
			out.WriteByte('\n')
			continue
		}

		if strings.HasPrefix(trimmed, "#") {
			kind := "segment"
			if isMaster && (strings.HasPrefix(trimmed, "#EXT-X-MEDIA:") || strings.HasPrefix(trimmed, "#EXT-X-I-FRAME-STREAM-INF:")) {
				kind = "playlist"
			}
			line = uriAttribute.ReplaceAllStringFunc(line, func(match string) string {
				parts := uriAttribute.FindStringSubmatch(match)
				if len(parts) != 2 {
					return match
				}
				absolute := resolveURL(base, parts[1])
				if absolute == "" {
					return match
				}
				child, err := s.childGrant(parent, absolute, kind)
				if err != nil {
					return match
				}
				return `URI="` + child + `"`
			})
			out.WriteString(line)
			out.WriteByte('\n')
			continue
		}

		kind := "segment"
		if isMaster {
			kind = "playlist"
		}
		absolute := resolveURL(base, trimmed)
		if absolute == "" {
			out.WriteString(line)
			out.WriteByte('\n')
			continue
		}
		child, err := s.childGrant(parent, absolute, kind)
		if err != nil {
			return "", err
		}
		out.WriteString(child)
		out.WriteByte('\n')
	}

	return out.String(), nil
}

func (s *Server) childGrant(parent token.Claims, mediaURL, kind string) (string, error) {
	child, err := s.signer.Issue(token.Claims{
		StreamID:  parent.StreamID,
		LineID:    parent.LineID,
		SessionID: parent.SessionID,
		URL:       mediaURL,
		Scope:     kind,
		ExpiresAt: time.Now().Add(5 * time.Minute).Unix(),
	})
	if err != nil {
		return "", err
	}

	return "/v1/" + kind + "s/" + child, nil
}

func resolveURL(base *url.URL, reference string) string {
	ref, err := url.Parse(reference)
	if err != nil {
		return ""
	}

	return base.ResolveReference(ref).String()
}

func fetchPlaylist(rawURL string) (string, error) {
	parsed, err := url.Parse(rawURL)
	if err != nil || (parsed.Scheme != "http" && parsed.Scheme != "https") {
		return "", errors.New("invalid playlist URL")
	}

	client := &http.Client{Timeout: 20 * time.Second}
	resp, err := client.Get(rawURL)
	if err != nil {
		return "", err
	}
	defer resp.Body.Close()

	if resp.StatusCode < 200 || resp.StatusCode >= 300 {
		return "", fmt.Errorf("origin status %d", resp.StatusCode)
	}

	body, err := io.ReadAll(io.LimitReader(resp.Body, 2<<20))
	if err != nil {
		return "", err
	}
	if len(body) == 0 || !strings.HasPrefix(strings.TrimSpace(string(body)), "#EXTM3U") {
		return "", errors.New("not an HLS playlist")
	}

	return string(body), nil
}
