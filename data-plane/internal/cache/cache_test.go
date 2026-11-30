package cache

import (
	"context"
	"net/http"
	"net/http/httptest"
	"net/url"
	"os"
	"sync"
	"sync/atomic"
	"testing"
	"time"
)

func TestSingleFlightFetchesOnce(t *testing.T) {
	var hits atomic.Int32
	origin := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		hits.Add(1)
		time.Sleep(50 * time.Millisecond)
		_, _ = w.Write([]byte("segment-bytes"))
	}))
	defer origin.Close()

	u, _ := url.Parse(origin.URL)
	c, err := New(Options{
		Dir:          t.TempDir(),
		TTL:          time.Minute,
		MaxBytes:     1 << 20,
		AllowedHosts: []string{u.Hostname()},
		AllowPrivate: true,
	})
	if err != nil {
		t.Fatal(err)
	}

	var wg sync.WaitGroup
	for i := 0; i < 8; i++ {
		wg.Add(1)
		go func() {
			defer wg.Done()
			path, size, _, err := c.Get(context.Background(), origin.URL+"/seg.ts")
			if err != nil {
				t.Errorf("get: %v", err)
				return
			}
			if size != int64(len("segment-bytes")) {
				t.Errorf("size = %d", size)
			}
			if _, err := os.Stat(path); err != nil {
				t.Errorf("stat: %v", err)
			}
		}()
	}
	wg.Wait()

	if got := hits.Load(); got != 1 {
		t.Fatalf("origin hits = %d, want 1", got)
	}
}

func TestRejectsDisallowedHost(t *testing.T) {
	c, err := New(Options{
		Dir:          t.TempDir(),
		TTL:          time.Minute,
		MaxBytes:     1 << 20,
		AllowedHosts: []string{"allowed.example"},
	})
	if err != nil {
		t.Fatal(err)
	}

	if _, _, _, err := c.Get(context.Background(), "https://evil.example/a.ts"); err != ErrHostNotAllowed {
		t.Fatalf("expected ErrHostNotAllowed, got %v", err)
	}
}

func TestRejectsPrivateIPByDefault(t *testing.T) {
	c, err := New(Options{
		Dir:          t.TempDir(),
		TTL:          time.Minute,
		MaxBytes:     1 << 20,
		AllowedHosts: []string{"127.0.0.1"},
	})
	if err != nil {
		t.Fatal(err)
	}

	if _, _, _, err := c.Get(context.Background(), "http://127.0.0.1/a.ts"); err != ErrHostNotAllowed {
		t.Fatalf("expected ErrHostNotAllowed, got %v", err)
	}
}
