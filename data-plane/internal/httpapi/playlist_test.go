package httpapi

import (
	"net/http"
	"net/http/httptest"
	"strings"
	"testing"
	"time"

	"github.com/TalaveraSama/fork-panel-core/data-plane/internal/cache"
	"github.com/TalaveraSama/fork-panel-core/data-plane/internal/token"
)

func TestPlaylistRewrite(t *testing.T) {
	var origin *httptest.Server
	origin = httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		switch r.URL.Path {
		case "/master.m3u8":
			_, _ = w.Write([]byte("#EXTM3U\n#EXT-X-STREAM-INF:BANDWIDTH=1000000\nvariant.m3u8\n"))
		case "/variant.m3u8":
			_, _ = w.Write([]byte("#EXTM3U\n#EXTINF:6.0,\nseg.ts\n"))
		case "/seg.ts":
			_, _ = w.Write([]byte("segment"))
		default:
			http.NotFound(w, r)
		}
	}))
	defer origin.Close()

	signer, _ := token.NewSigner("0123456789abcdef0123456789abcdef", time.Minute)
	raw, _ := signer.Issue(token.Claims{
		StreamID: "s1", LineID: "l1", URL: origin.URL + "/master.m3u8", Scope: "playlist",
	})

	c, err := cache.New(cache.Options{
		Dir:          t.TempDir(),
		TTL:          time.Minute,
		MaxBytes:     1 << 20,
		AllowedHosts: []string{strings.TrimPrefix(origin.URL, "http://")},
		AllowPrivate: true,
	})
	if err != nil {
		t.Fatal(err)
	}

	server := httptest.NewServer(New(signer, c).Handler())
	defer server.Close()

	resp, err := http.Get(server.URL + "/v1/playlists/" + raw)
	if err != nil {
		t.Fatal(err)
	}
	defer resp.Body.Close()
	if resp.StatusCode != http.StatusOK {
		t.Fatalf("status = %d", resp.StatusCode)
	}

	body := make([]byte, 4096)
	n, _ := resp.Body.Read(body)
	text := string(body[:n])
	if !strings.Contains(text, "/v1/playlists/") || strings.Contains(text, "variant.m3u8") {
		t.Fatalf("playlist was not rewritten: %s", text)
	}
}
