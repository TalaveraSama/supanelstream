package httpapi

import (
	"net/http"
	"net/url"
	"sync"
	"time"
)

// sessionHeartbeat keeps a line session alive while the data plane serves its
// segments. Calls are throttled per session so a 2-second HLS segment does not
// become a request storm against the control plane.
type sessionHeartbeat struct {
	baseURL  string
	interval time.Duration
	client   *http.Client

	mu   sync.Mutex
	last map[string]time.Time
}

func newSessionHeartbeat(baseURL string) *sessionHeartbeat {
	return &sessionHeartbeat{
		baseURL:  baseURL,
		interval: 30 * time.Second,
		client:   &http.Client{Timeout: 2 * time.Second},
		last:     make(map[string]time.Time),
	}
}

func (h *sessionHeartbeat) enabled() bool {
	return h != nil && h.baseURL != ""
}

func (h *sessionHeartbeat) touch(sessionID string) {
	if !h.enabled() || sessionID == "" {
		return
	}

	now := time.Now()
	h.mu.Lock()
	if previous, ok := h.last[sessionID]; ok && now.Sub(previous) < h.interval {
		h.mu.Unlock()
		return
	}
	h.last[sessionID] = now
	if len(h.last) > 10000 {
		for id, at := range h.last {
			if now.Sub(at) > 10*time.Minute {
				delete(h.last, id)
			}
		}
	}
	h.mu.Unlock()

	go func() {
		request, err := http.NewRequest(http.MethodPost, h.baseURL+"/api/v1/line-sessions/"+url.PathEscape(sessionID)+"/heartbeat", nil)
		if err != nil {
			return
		}
		response, err := h.client.Do(request)
		if err != nil {
			return
		}
		_ = response.Body.Close()
	}()
}
