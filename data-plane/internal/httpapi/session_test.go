package httpapi

import (
	"net/http"
	"net/http/httptest"
	"sync/atomic"
	"testing"
	"time"
)

func TestSessionHeartbeatIsThrottledAndSent(t *testing.T) {
	var calls atomic.Int64
	server := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		calls.Add(1)
		w.WriteHeader(http.StatusOK)
	}))
	defer server.Close()

	h := newSessionHeartbeat(server.URL)
	h.interval = 150 * time.Millisecond
	h.touch("session-1")
	time.Sleep(100 * time.Millisecond)
	h.touch("session-1")
	time.Sleep(100 * time.Millisecond)
	h.touch("session-1")
	time.Sleep(100 * time.Millisecond)

	if got := calls.Load(); got != 2 {
		t.Fatalf("expected 2 heartbeats after throttle, got %d", got)
	}
}

func TestSessionHeartbeatDisabledWithoutBaseURL(t *testing.T) {
	h := newSessionHeartbeat("")
	h.touch("session-1")
	if h.enabled() {
		t.Fatal("heartbeat should be disabled")
	}
}

