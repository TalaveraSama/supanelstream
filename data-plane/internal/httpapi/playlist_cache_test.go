package httpapi

import (
	"net/http"
	"net/http/httptest"
	"sync"
	"sync/atomic"
	"testing"
	"time"
)

func TestPlaylistCacheSharesConcurrentFetches(t *testing.T) {
	var calls atomic.Int32
	origin := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		calls.Add(1)
		time.Sleep(50 * time.Millisecond)
		_, _ = w.Write([]byte("#EXTM3U\n#EXTINF:4,\nseg.ts\n"))
	}))
	defer origin.Close()

	c := newPlaylistCache()
	var wg sync.WaitGroup
	for i := 0; i < 8; i++ {
		wg.Add(1)
		go func() {
			defer wg.Done()
			body, _, err := c.get(origin.URL, func() (string, error) {
				resp, err := http.Get(origin.URL)
				if err != nil {
					return "", err
				}
				defer resp.Body.Close()
				buf := make([]byte, 1024)
				n, _ := resp.Body.Read(buf)
				return string(buf[:n]), nil
			})
			if err != nil || body == "" {
				t.Errorf("get: body=%q err=%v", body, err)
			}
		}()
	}
	wg.Wait()

	if got := calls.Load(); got != 1 {
		t.Fatalf("origin calls = %d, want 1", got)
	}
}

func TestPlaylistCacheServesCachedValue(t *testing.T) {
	c := newPlaylistCache()
	calls := 0
	fetch := func() (string, error) { calls++; return "#EXTM3U\n", nil }

	_, shared, _ := c.get("https://origin.example/live.m3u8", fetch)
	if shared {
		t.Fatal("first fetch should not be shared")
	}
	_, shared, _ = c.get("https://origin.example/live.m3u8", fetch)
	if !shared || calls != 1 {
		t.Fatalf("expected cache hit, shared=%v calls=%d", shared, calls)
	}
}
