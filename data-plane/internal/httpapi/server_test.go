package httpapi

import (
	"encoding/json"
	"io"
	"net/http"
	"net/http/httptest"
	"net/url"
	"os"
	"testing"
	"time"

	"github.com/TalaveraSama/fork-panel-core/data-plane/internal/cache"
	"github.com/TalaveraSama/fork-panel-core/data-plane/internal/token"
)

func testServer(t *testing.T) (*Server, string) {
	t.Helper()
	origin := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		_, _ = w.Write([]byte("0123456789abcdef"))
	}))
	t.Cleanup(origin.Close)

	u, _ := url.Parse(origin.URL)
	c, err := cache.New(cache.Options{
		Dir:          t.TempDir(),
		TTL:          time.Minute,
		MaxBytes:     1 << 20,
		AllowedHosts: []string{u.Hostname()},
		AllowPrivate: true,
	})
	if err != nil {
		t.Fatal(err)
	}

	signer, err := token.NewSigner("0123456789abcdef0123456789abcdef", time.Minute)
	if err != nil {
		t.Fatal(err)
	}

	raw, err := signer.Issue(token.Claims{
		StreamID: "s1", LineID: "l1", SessionID: "sess1", URL: origin.URL + "/seg.ts",
	})
	if err != nil {
		t.Fatal(err)
	}

	return New(signer, c), raw
}

func TestSegmentAndRange(t *testing.T) {
	server, raw := testServer(t)
	ts := httptest.NewServer(server.Handler())
	defer ts.Close()

	resp, err := http.Get(ts.URL + "/v1/segments/" + raw)
	if err != nil {
		t.Fatal(err)
	}
	defer resp.Body.Close()
	if resp.StatusCode != http.StatusOK {
		t.Fatalf("status = %d", resp.StatusCode)
	}

	req, _ := http.NewRequest(http.MethodGet, ts.URL+"/v1/segments/"+raw, nil)
	req.Header.Set("Range", "bytes=0-3")
	rangeResp, err := http.DefaultClient.Do(req)
	if err != nil {
		t.Fatal(err)
	}
	defer rangeResp.Body.Close()
	if rangeResp.StatusCode != http.StatusPartialContent {
		t.Fatalf("range status = %d", rangeResp.StatusCode)
	}
	body, err := io.ReadAll(rangeResp.Body)
	if err != nil {
		t.Fatal(err)
	}
	t.Logf("range headers=%v body=%q", rangeResp.Header, body)
	if string(body) != "0123" {
		t.Fatalf("range body = %q", body)
	}
}

func TestInvalidGrant(t *testing.T) {
	server, _ := testServer(t)
	ts := httptest.NewServer(server.Handler())
	defer ts.Close()

	resp, err := http.Get(ts.URL + "/v1/segments/not-a-token")
	if err != nil {
		t.Fatal(err)
	}
	defer resp.Body.Close()
	if resp.StatusCode != http.StatusUnauthorized {
		t.Fatalf("status = %d", resp.StatusCode)
	}
}

func TestHealth(t *testing.T) {
	server, _ := testServer(t)
	ts := httptest.NewServer(server.Handler())
	defer ts.Close()

	resp, err := http.Get(ts.URL + "/healthz")
	if err != nil {
		t.Fatal(err)
	}
	defer resp.Body.Close()
	if resp.StatusCode != http.StatusOK {
		t.Fatalf("status = %d", resp.StatusCode)
	}
}


func TestOfflineFallbackServesPlaceholderWhenOriginDies(t *testing.T) {
	origin := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		_, _ = w.Write([]byte("0123456789abcdef"))
	}))
	u, _ := url.Parse(origin.URL)

	c, err := cache.New(cache.Options{
		Dir:          t.TempDir(),
		TTL:          time.Minute,
		MaxBytes:     1 << 20,
		AllowedHosts: []string{u.Hostname()},
		AllowPrivate: true,
	})
	if err != nil {
		t.Fatal(err)
	}

	signer, err := token.NewSigner("0123456789abcdef0123456789abcdef", time.Minute)
	if err != nil {
		t.Fatal(err)
	}

	offline := t.TempDir() + "/offline.ts"
	if err := os.WriteFile(offline, []byte("offline-placeholder-ts"), 0o644); err != nil {
		t.Fatal(err)
	}

	server := New(signer, c)
	server.SetOfflineFile(offline)

	raw, err := signer.Issue(token.Claims{
		StreamID: "s1", LineID: "l1", SessionID: "sess1", URL: origin.URL + "/seg.ts",
	})
	if err != nil {
		t.Fatal(err)
	}

	// The origin dies: with buffer drained, segments can no longer be fetched.
	origin.Close()

	ts := httptest.NewServer(server.Handler())
	defer ts.Close()

	resp, err := http.Get(ts.URL + "/v1/segments/" + raw)
	if err != nil {
		t.Fatal(err)
	}
	defer resp.Body.Close()
	if resp.StatusCode != http.StatusOK {
		t.Fatalf("status = %d", resp.StatusCode)
	}
	if resp.Header.Get("X-Offline-Fallback") != "1" {
		t.Fatalf("missing offline marker")
	}
	if ct := resp.Header.Get("Content-Type"); ct != "video/mp2t" {
		t.Fatalf("content type = %q", ct)
	}
	body, err := io.ReadAll(resp.Body)
	if err != nil {
		t.Fatal(err)
	}
	if string(body) != "offline-placeholder-ts" {
		t.Fatalf("body = %q", body)
	}
}

func TestWithoutOfflineFileTheOriginErrorSurfaces(t *testing.T) {
	origin := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		_, _ = w.Write([]byte("0123456789abcdef"))
	}))
	u, _ := url.Parse(origin.URL)

	c, err := cache.New(cache.Options{
		Dir:          t.TempDir(),
		TTL:          time.Minute,
		MaxBytes:     1 << 20,
		AllowedHosts: []string{u.Hostname()},
		AllowPrivate: true,
	})
	if err != nil {
		t.Fatal(err)
	}

	signer, err := token.NewSigner("0123456789abcdef0123456789abcdef", time.Minute)
	if err != nil {
		t.Fatal(err)
	}

	// No SetOfflineFile call: the data plane keeps failing loudly.
	server := New(signer, c)

	raw, err := signer.Issue(token.Claims{
		StreamID: "s1", LineID: "l1", SessionID: "sess1", URL: origin.URL + "/seg.ts",
	})
	if err != nil {
		t.Fatal(err)
	}

	origin.Close()

	ts := httptest.NewServer(server.Handler())
	defer ts.Close()

	resp, err := http.Get(ts.URL + "/v1/segments/" + raw)
	if err != nil {
		t.Fatal(err)
	}
	defer resp.Body.Close()
	if resp.StatusCode != http.StatusBadGateway {
		t.Fatalf("status = %d", resp.StatusCode)
	}
}

func TestStatsEndpointReportsTotals(t *testing.T) {
	server, raw := testServer(t)
	ts := httptest.NewServer(server.Handler())
	defer ts.Close()

	resp, err := http.Get(ts.URL + "/v1/segments/" + raw)
	if err != nil {
		t.Fatal(err)
	}
	defer resp.Body.Close()

	statsResp, err := http.Get(ts.URL + "/v1/stats")
	if err != nil {
		t.Fatal(err)
	}
	defer statsResp.Body.Close()
	if statsResp.StatusCode != http.StatusOK {
		t.Fatalf("stats status = %d", statsResp.StatusCode)
	}

	var stats struct {
		Service          string `json:"service"`
		Requests         uint64 `json:"requests"`
		CacheMisses      uint64 `json:"cache_misses"`
		Bytes            uint64 `json:"bytes"`
		Errors           uint64 `json:"errors"`
		OfflineFallbacks uint64 `json:"offline_fallbacks"`
		UptimeSeconds    uint64 `json:"uptime_seconds"`
	}
	if err := json.NewDecoder(statsResp.Body).Decode(&stats); err != nil {
		t.Fatal(err)
	}
	if stats.Service != "data-plane" || stats.Requests == 0 || stats.Bytes == 0 || stats.UptimeSeconds > 60 {
		t.Fatalf("unexpected stats: %+v", stats)
	}
}
