package main

import (
	"context"
	"encoding/json"
	"flag"
	"fmt"
	"log"
	"net"
	"net/http"
	"net/http/httputil"
	"net/url"
	"os"
	"os/signal"
	"strings"
	"sync"
	"sync/atomic"
	"syscall"
	"time"
)

// Config is the on-disk load balancer configuration.
type Config struct {
	Listen    string    `json:"listen"`
	AdminToken string   `json:"admin_token"`
	HealthPath string   `json:"health_path"`
	Backends  []BackendConfig `json:"backends"`
	RegistryURL string `json:"registry_url"`
	RegistryToken string `json:"registry_token"`
	RegistryIntervalSeconds int `json:"registry_interval_seconds"`
}

type BackendConfig struct {
	Name string `json:"name"`
	URL  string `json:"url"`
}

// Backend is a live upstream with its own reverse proxy and counters.
type Backend struct {
	Name  string
	URL   *url.URL
	Proxy *httputil.ReverseProxy

	healthy atomic.Bool
	active  atomic.Int64
	total   atomic.Uint64
}

// LoadBalancer owns the upstream set and routes requests.
type LoadBalancer struct {
	listen    string
	adminToken string
	healthPath string
	mu        sync.RWMutex
	backends  []*Backend
	registryURL string
	registryToken string
	registryInterval time.Duration
	rr        atomic.Uint64
}

func loadConfig(path string) (*Config, error) {
	raw, err := os.ReadFile(path)
	if err != nil {
		return nil, err
	}
	var cfg Config
	dec := json.NewDecoder(strings.NewReader(string(raw)))
	dec.DisallowUnknownFields()
	if err := dec.Decode(&cfg); err != nil {
		return nil, err
	}
	if cfg.Listen == "" {
		cfg.Listen = ":8088"
	}
	if cfg.HealthPath == "" {
		cfg.HealthPath = "/"
	}
	if len(cfg.Backends) == 0 && cfg.RegistryURL == "" {
		return nil, fmt.Errorf("no backends configured")
	}
	return &cfg, nil
}

func newBackend(bc BackendConfig) (*Backend, error) {
	target, err := url.Parse(bc.URL)
	if err != nil || target.Scheme == "" || target.Host == "" {
		return nil, fmt.Errorf("invalid backend %q: %v", bc.Name, err)
	}
	name := bc.Name
	if name == "" {
		name = target.Host
	}
	proxy := httputil.NewSingleHostReverseProxy(target)
	proxy.Transport = &http.Transport{
		Proxy:                 http.ProxyFromEnvironment,
		MaxIdleConns:          100,
		MaxIdleConnsPerHost:   50,
		IdleConnTimeout:       90 * time.Second,
		ResponseHeaderTimeout: 15 * time.Second,
	}
	proxy.ErrorHandler = func(w http.ResponseWriter, _ *http.Request, _ error) {
		http.Error(w, "upstream unavailable", http.StatusBadGateway)
	}
	backend := &Backend{Name: name, URL: target, Proxy: proxy}
	backend.healthy.Store(true)

	return backend, nil
}

func newLoadBalancer(cfg *Config) (*LoadBalancer, error) {
	interval := 15 * time.Second
	if cfg.RegistryIntervalSeconds > 0 {
		interval = time.Duration(cfg.RegistryIntervalSeconds) * time.Second
	}
	lb := &LoadBalancer{
		listen:           cfg.Listen,
		adminToken:       cfg.AdminToken,
		healthPath:       cfg.HealthPath,
		registryURL:      cfg.RegistryURL,
		registryToken:    cfg.RegistryToken,
		registryInterval: interval,
	}
	for _, bc := range cfg.Backends {
		backend, err := newBackend(bc)
		if err != nil {
			return nil, err
		}
		lb.backends = append(lb.backends, backend)
	}
	return lb, nil
}

func (lb *LoadBalancer) currentBackends() []*Backend {
	lb.mu.RLock()
	defer lb.mu.RUnlock()
	out := make([]*Backend, len(lb.backends))
	copy(out, lb.backends)
	return out
}

func (lb *LoadBalancer) replaceBackends(backends []*Backend) {
	lb.mu.Lock()
	lb.backends = backends
	lb.mu.Unlock()
}

func (lb *LoadBalancer) refreshRegistry(ctx context.Context) error {
	if lb.registryURL == "" {
		return nil
	}
	req, err := http.NewRequestWithContext(ctx, http.MethodGet, lb.registryURL, nil)
	if err != nil {
		return err
	}
	if lb.registryToken != "" {
		req.Header.Set("X-LB-Token", lb.registryToken)
	}
	response, err := (&http.Client{Timeout: 5 * time.Second}).Do(req)
	if err != nil {
		return err
	}
	defer response.Body.Close()
	if response.StatusCode != http.StatusOK {
		return fmt.Errorf("registry status %d", response.StatusCode)
	}

	var payload struct {
		Backends []BackendConfig `json:"backends"`
	}
	if err := json.NewDecoder(response.Body).Decode(&payload); err != nil {
		return err
	}
	if len(payload.Backends) == 0 {
		return nil
	}

	next := make([]*Backend, 0, len(payload.Backends))
	for _, bc := range payload.Backends {
		backend, err := newBackend(bc)
		if err != nil {
			continue
		}
		next = append(next, backend)
	}
	if len(next) == 0 {
		return nil
	}

	current := lb.currentBackends()
	same := len(current) == len(next)
	if same {
		for i := range current {
			if current[i].Name != next[i].Name || current[i].URL.String() != next[i].URL.String() {
				same = false
				break
			}
		}
	}
	if !same {
		lb.replaceBackends(next)
	}
	return nil
}

func (lb *LoadBalancer) registryLoop(ctx context.Context) {
	if lb.registryURL == "" {
		return
	}
	_ = lb.refreshRegistry(ctx)
	ticker := time.NewTicker(lb.registryInterval)
	defer ticker.Stop()
	for {
		select {
		case <-ctx.Done():
			return
		case <-ticker.C:
			_ = lb.refreshRegistry(ctx)
		}
	}
}

func (lb *LoadBalancer) healthCheck(ctx context.Context) {
	ticker := time.NewTicker(5 * time.Second)
	defer ticker.Stop()
	client := &http.Client{Timeout: 3 * time.Second}
	for {
		select {
		case <-ctx.Done():
			return
		case <-ticker.C:
			for _, b := range lb.currentBackends() {
				probeURL := *b.URL
				probeURL.Path = singleJoiningSlash(probeURL.Path, lb.healthPath)
				req, _ := http.NewRequestWithContext(ctx, http.MethodGet, probeURL.String(), nil)
				resp, err := client.Do(req)
				ok := false
				if err == nil {
					ok = resp.StatusCode < 500
					resp.Body.Close()
				}
				b.healthy.Store(ok)
			}
		}
	}
}

func singleJoiningSlash(a, b string) string {
	aslash := strings.HasSuffix(a, "/")
	bslash := strings.HasPrefix(b, "/")
	switch {
	case aslash && bslash:
		return a + b[1:]
	case !aslash && !bslash:
		return a + "/" + b
	}
	return a + b
}

func remoteIP(r *http.Request) string {
	host, _, err := net.SplitHostPort(r.RemoteAddr)
	if err != nil {
		return r.RemoteAddr
	}
	return host
}

func (lb *LoadBalancer) isLoopback(r *http.Request) bool {
	ip := net.ParseIP(remoteIP(r))
	return ip != nil && ip.IsLoopback()
}

func (lb *LoadBalancer) pick(r *http.Request) *Backend {
	healthy := make([]*Backend, 0)
	for _, b := range lb.currentBackends() {
		if b.healthy.Load() {
			healthy = append(healthy, b)
		}
	}
	if len(healthy) == 0 {
		return nil
	}

	if cookie, err := r.Cookie("fpc_lb"); err == nil {
		for _, b := range healthy {
			if b.Name == cookie.Value {
				return b
			}
		}
	}

	// Least active, round-robin on ties, for new sessions.
	best := healthy[0]
	for _, b := range healthy[1:] {
		if b.active.Load() < best.active.Load() {
			best = b
		}
	}
	return best
}

func (lb *LoadBalancer) ServeHTTP(w http.ResponseWriter, r *http.Request) {
	if strings.HasPrefix(r.URL.Path, "/__lb/") {
		lb.admin(w, r)
		return
	}

	backend := lb.pick(r)
	if backend == nil {
		http.Error(w, "no healthy upstream", http.StatusServiceUnavailable)
		return
	}

	if _, err := r.Cookie("fpc_lb"); err != nil {
		http.SetCookie(w, &http.Cookie{
			Name:     "fpc_lb",
			Value:    backend.Name,
			Path:     "/",
			HttpOnly: true,
			SameSite: http.SameSiteLaxMode,
			MaxAge:   86400,
		})
	}

	clientIP := remoteIP(r)
	r.Header.Set("X-Real-IP", clientIP)
	if prior := r.Header.Get("X-Forwarded-For"); prior != "" {
		r.Header.Set("X-Forwarded-For", prior+", "+clientIP)
	} else {
		r.Header.Set("X-Forwarded-For", clientIP)
	}
	if r.TLS != nil {
		r.Header.Set("X-Forwarded-Proto", "https")
	} else {
		r.Header.Set("X-Forwarded-Proto", "http")
	}

	backend.active.Add(1)
	backend.total.Add(1)
	defer backend.active.Add(-1)
	w.Header().Set("X-FPC-Backend", backend.Name)
	backend.Proxy.ServeHTTP(w, r)
}

func (lb *LoadBalancer) admin(w http.ResponseWriter, r *http.Request) {
	if !lb.isLoopback(r) {
		if lb.adminToken == "" || r.Header.Get("X-LB-Token") != lb.adminToken {
			http.Error(w, "forbidden", http.StatusForbidden)
			return
		}
	}

	switch r.URL.Path {
	case "/__lb/health":
		writeJSON(w, map[string]any{
			"status":   "ok",
			"backends": lb.snapshot(),
		})
	case "/__lb/stats":
		writeJSON(w, map[string]any{
			"backends": lb.snapshot(),
		})
	default:
		http.NotFound(w, r)
	}
}

func (lb *LoadBalancer) snapshot() []map[string]any {
	backends := lb.currentBackends()
	out := make([]map[string]any, 0, len(backends))
	for _, b := range backends {
		out = append(out, map[string]any{
			"name":    b.Name,
			"url":     b.URL.String(),
			"healthy": b.healthy.Load(),
			"active":  b.active.Load(),
			"total":   b.total.Load(),
		})
	}
	return out
}

func writeJSON(w http.ResponseWriter, v any) {
	w.Header().Set("Content-Type", "application/json")
	_ = json.NewEncoder(w).Encode(v)
}

func main() {
	configPath := flag.String("config", "/etc/fpc-lb/config.json", "path to config file")
	listen := flag.String("listen", "", "override listen address")
	flag.Parse()

	cfg, err := loadConfig(*configPath)
	if err != nil {
		log.Fatalf("config: %v", err)
	}
	if *listen != "" {
		cfg.Listen = *listen
	}
	lb, err := newLoadBalancer(cfg)
	if err != nil {
		log.Fatalf("setup: %v", err)
	}

	ctx, stop := signal.NotifyContext(context.Background(), syscall.SIGINT, syscall.SIGTERM)
	defer stop()
	go lb.healthCheck(ctx)
	go lb.registryLoop(ctx)

	srv := &http.Server{
		Addr:              lb.listen,
		Handler:           lb,
		ReadHeaderTimeout: 10 * time.Second,
		IdleTimeout:       120 * time.Second,
	}

	go func() {
		<-ctx.Done()
		shutdownCtx, cancel := context.WithTimeout(context.Background(), 10*time.Second)
		defer cancel()
		_ = srv.Shutdown(shutdownCtx)
	}()

	log.Printf("fpc-lb listening on %s with %d backend(s)", lb.listen, len(lb.backends))
	if err := srv.ListenAndServe(); err != nil && err != http.ErrServerClosed {
		log.Fatalf("serve: %v", err)
	}
}
