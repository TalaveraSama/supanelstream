// Package cache implements a bounded, single-flight media segment cache.
//
// The cache is deliberately independent from HTTP delivery: callers receive a
// local file path and serve it with http.ServeContent (which supports Range).
package cache

import (
	"context"
	"crypto/sha256"
	"encoding/hex"
	"errors"
	"fmt"
	"io"
	"net"
	"net/http"
	"net/url"
	"os"
	"path"
	"path/filepath"
	"strings"
	"sync"
	"time"
)

var (
	ErrHostNotAllowed = errors.New("origin host is not allowed")
	ErrTooLarge       = errors.New("segment exceeds size limit")
	ErrUpstream       = errors.New("origin returned an error")
)

type Options struct {
	Dir          string
	TTL          time.Duration
	MaxBytes     int64
	AllowedHosts []string
	AllowPrivate bool
	Client       *http.Client
}

type Cache struct {
	dir      string
	ttl      time.Duration
	maxBytes int64
	allowed  map[string]struct{}
	private  bool
	client   *http.Client

	mu      sync.Mutex
	flights map[string]*flight
}

type flight struct {
	done chan struct{}
	path string
	size int64
	hit  bool
	err  error
}

func New(opts Options) (*Cache, error) {
	if opts.Dir == "" || opts.TTL <= 0 || opts.MaxBytes <= 0 {
		return nil, errors.New("dir, ttl and max bytes are required")
	}
	if len(opts.AllowedHosts) == 0 {
		return nil, errors.New("at least one allowed origin host is required")
	}
	if err := os.MkdirAll(opts.Dir, 0o755); err != nil {
		return nil, fmt.Errorf("create cache dir: %w", err)
	}

	allowed := make(map[string]struct{}, len(opts.AllowedHosts))
	for _, host := range opts.AllowedHosts {
		host = strings.ToLower(strings.TrimSpace(host))
		if host != "" {
			allowed[host] = struct{}{}
		}
	}

	c := &Cache{
		dir:      opts.Dir,
		ttl:      opts.TTL,
		maxBytes: opts.MaxBytes,
		allowed:  allowed,
		private:  opts.AllowPrivate,
		client:   opts.Client,
		flights:  make(map[string]*flight),
	}

	if c.client == nil {
		transport := http.DefaultTransport.(*http.Transport).Clone()
		// Media fetches must not go through a forward proxy: dial-time IP
		// validation below has to see the real target address.
		transport.Proxy = nil
		transport.DialContext = c.dialValidated
		c.client = &http.Client{
			Timeout:   30 * time.Second,
			Transport: transport,
			CheckRedirect: func(req *http.Request, via []*http.Request) error {
				if len(via) >= 5 {
					return errors.New("too many redirects")
				}
				return c.validate(req.URL)
			},
		}
	}

	_ = c.prune()

	return c, nil
}

// Get returns a fresh local path for rawURL. Concurrent callers for the same
// URL share one origin fetch (single-flight).
func (c *Cache) Get(ctx context.Context, rawURL string) (path string, size int64, hit bool, err error) {
	parsed, err := url.Parse(rawURL)
	if err != nil {
		return "", 0, false, err
	}
	if err := c.validate(parsed); err != nil {
		return "", 0, false, err
	}

	key := sha256.Sum256([]byte(parsed.String()))
	file := filepath.Join(c.dir, hex.EncodeToString(key[:])+extension(parsed.Path))

	if fi, statErr := os.Stat(file); statErr == nil && time.Since(fi.ModTime()) < c.ttl {
		return file, fi.Size(), true, nil
	}

	c.mu.Lock()
	if existing, ok := c.flights[keyString(key)]; ok {
		c.mu.Unlock()
		select {
		case <-existing.done:
			return existing.path, existing.size, existing.hit, existing.err
		case <-ctx.Done():
			return "", 0, false, ctx.Err()
		}
	}

	f := &flight{done: make(chan struct{})}
	c.flights[keyString(key)] = f
	c.mu.Unlock()

	defer func() {
		f.path, f.size, f.hit, f.err = path, size, hit, err
		c.mu.Lock()
		delete(c.flights, keyString(key))
		c.mu.Unlock()
		close(f.done)
	}()

	path, size, err = c.fetch(ctx, parsed, file)

	return path, size, false, err
}

// dialValidated resolves the target host once and refuses private,
// loopback, link-local, multicast and unspecified addresses (unless
// AllowPrivate). It closes the DNS-rebinding gap left by hostname
// allow-listing in validate().
func (c *Cache) dialValidated(ctx context.Context, network, addr string) (net.Conn, error) {
	host, port, err := net.SplitHostPort(addr)
	if err != nil {
		return nil, err
	}
	resolved, err := net.DefaultResolver.LookupIPAddr(ctx, host)
	if err != nil {
		return nil, err
	}
	dialer := &net.Dialer{Timeout: 10 * time.Second, KeepAlive: 30 * time.Second}
	var firstErr error
	for _, candidate := range resolved {
		ip := candidate.IP
		if !c.private && (ip.IsLoopback() || ip.IsPrivate() || ip.IsLinkLocalUnicast() || ip.IsUnspecified() || ip.IsMulticast()) {
			if firstErr == nil {
				firstErr = ErrHostNotAllowed
			}
			continue
		}
		conn, dialErr := dialer.DialContext(ctx, network, net.JoinHostPort(ip.String(), port))
		if dialErr == nil {
			return conn, nil
		}
		if firstErr == nil {
			firstErr = dialErr
		}
	}
	if firstErr == nil {
		firstErr = ErrHostNotAllowed
	}
	return nil, firstErr
}

func (c *Cache) validate(u *url.URL) error {
	if u.Scheme != "http" && u.Scheme != "https" {
		return fmt.Errorf("unsupported scheme %q", u.Scheme)
	}
	host := strings.ToLower(u.Hostname())
	if host == "" {
		return ErrHostNotAllowed
	}
	if _, ok := c.allowed["*"]; !ok {
		if _, ok := c.allowed[host]; !ok {
			return ErrHostNotAllowed
		}
	}
	if ip := net.ParseIP(host); ip != nil && !c.private {
		if ip.IsLoopback() || ip.IsPrivate() || ip.IsLinkLocalUnicast() || ip.IsUnspecified() {
			return ErrHostNotAllowed
		}
	}

	return nil
}

func (c *Cache) fetch(ctx context.Context, u *url.URL, destination string) (string, int64, error) {
	req, err := http.NewRequestWithContext(ctx, http.MethodGet, u.String(), nil)
	if err != nil {
		return "", 0, err
	}
	req.Header.Set("Accept", "*/*")
	req.Header.Set("User-Agent", "SuStreamPanel-DataPlane/0.1")

	resp, err := c.client.Do(req)
	if err != nil {
		return "", 0, err
	}
	defer resp.Body.Close()

	if resp.StatusCode < 200 || resp.StatusCode >= 300 {
		return "", 0, fmt.Errorf("%w: status %d", ErrUpstream, resp.StatusCode)
	}
	if resp.ContentLength > c.maxBytes {
		return "", 0, ErrTooLarge
	}

	temp, err := os.CreateTemp(c.dir, ".part-*")
	if err != nil {
		return "", 0, err
	}
	tempName := temp.Name()
	defer func() { _ = os.Remove(tempName) }()

	written, err := io.Copy(temp, io.LimitReader(resp.Body, c.maxBytes+1))
	if closeErr := temp.Close(); err == nil {
		err = closeErr
	}
	if err != nil {
		return "", 0, err
	}
	if written > c.maxBytes {
		return "", 0, ErrTooLarge
	}
	if written == 0 {
		return "", 0, errors.New("empty segment")
	}
	if err := os.Chmod(tempName, 0o644); err != nil {
		return "", 0, err
	}
	if err := os.Rename(tempName, destination); err != nil {
		return "", 0, err
	}

	_ = c.prune()

	return destination, written, nil
}

func (c *Cache) prune() error {
	entries, err := os.ReadDir(c.dir)
	if err != nil {
		return err
	}

	cutoff := time.Now().Add(-2 * c.ttl)
	for _, entry := range entries {
		if entry.IsDir() {
			continue
		}
		info, err := entry.Info()
		if err != nil {
			continue
		}
		if info.ModTime().Before(cutoff) {
			_ = os.Remove(filepath.Join(c.dir, entry.Name()))
		}
	}

	return nil
}

func extension(mediaPath string) string {
	ext := strings.ToLower(path.Ext(mediaPath))
	switch ext {
	case ".ts", ".m4s", ".mp4", ".aac", ".key", ".vtt":
		return ext
	default:
		return ".bin"
	}
}

func keyString(key [32]byte) string {
	return hex.EncodeToString(key[:])
}
