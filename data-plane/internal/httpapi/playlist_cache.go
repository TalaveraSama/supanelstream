package httpapi

import (
	"sync"
	"time"
)

const playlistCacheTTL = 2 * time.Second

type playlistEntry struct {
	body    string
	expires time.Time
}

type playlistFlight struct {
	done chan struct{}
	body string
	err  error
}

type playlistCache struct {
	mu      sync.Mutex
	entries map[string]playlistEntry
	flights map[string]*playlistFlight
}

func newPlaylistCache() *playlistCache {
	return &playlistCache{
		entries: make(map[string]playlistEntry),
		flights: make(map[string]*playlistFlight),
	}
}

// get returns a cached playlist or joins an in-flight fetch. The returned
// shared flag is true when the value came from cache or another request.
func (c *playlistCache) get(rawURL string, fetch func() (string, error)) (string, bool, error) {
	now := time.Now()
	c.mu.Lock()
	if entry, ok := c.entries[rawURL]; ok && now.Before(entry.expires) {
		c.mu.Unlock()
		return entry.body, true, nil
	}
	if flight, ok := c.flights[rawURL]; ok {
		c.mu.Unlock()
		<-flight.done
		return flight.body, true, flight.err
	}
	flight := &playlistFlight{done: make(chan struct{})}
	c.flights[rawURL] = flight
	c.mu.Unlock()

	body, err := fetch()

	c.mu.Lock()
	if err == nil && body != "" {
		if len(c.entries) > 1024 {
			c.entries = make(map[string]playlistEntry)
		}
		c.entries[rawURL] = playlistEntry{body: body, expires: time.Now().Add(playlistCacheTTL)}
	}
	flight.body, flight.err = body, err
	delete(c.flights, rawURL)
	c.mu.Unlock()
	close(flight.done)

	return body, false, err
}
