package main

import (
	"net/http"
	"net/http/httptest"
	"strings"
	"testing"
)

func backendServer(name string) *httptest.Server {
	return httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		w.Header().Set("X-Backend", name)
		w.Header().Set("X-Seen-Real-IP", r.Header.Get("X-Real-IP"))
		_, _ = w.Write([]byte(name))
	}))
}

func testLB(t *testing.T, servers ...*httptest.Server) *LoadBalancer {
	t.Helper()
	cfg := &Config{Listen: ":0", HealthPath: "/"}
	for i, s := range servers {
		cfg.Backends = append(cfg.Backends, BackendConfig{
			Name: "b" + string(rune('1'+i)),
			URL:  s.URL,
		})
	}
	lb, err := newLoadBalancer(cfg)
	if err != nil {
		t.Fatal(err)
	}
	return lb
}

func TestProxiesAndSetsStickyCookie(t *testing.T) {
	a := backendServer("a")
	defer a.Close()
	b := backendServer("b")
	defer b.Close()
	lb := testLB(t, a, b)

	req := httptest.NewRequest(http.MethodGet, "http://panel.example/9Cn6kQtb/login", nil)
	req.RemoteAddr = "203.0.113.10:1234"
	rec := httptest.NewRecorder()
	lb.ServeHTTP(rec, req)

	if rec.Code != http.StatusOK {
		t.Fatalf("status = %d", rec.Code)
	}
	if got := rec.Header().Get("X-Backend"); got != "a" && got != "b" {
		t.Fatalf("unexpected backend %q", got)
	}
	cookie := rec.Result().Cookies()
	if len(cookie) == 0 || cookie[0].Name != "fpc_lb" {
		t.Fatalf("missing sticky cookie: %v", cookie)
	}
	if cookie[0].Value != rec.Header().Get("X-FPC-Backend") {
		t.Fatalf("cookie %q does not match backend %q", cookie[0].Value, rec.Header().Get("X-FPC-Backend"))
	}
}

func TestStickyCookieKeepsBackend(t *testing.T) {
	a := backendServer("a")
	defer a.Close()
	b := backendServer("b")
	defer b.Close()
	lb := testLB(t, a, b)

	req := httptest.NewRequest(http.MethodGet, "http://panel.example/", nil)
	req.AddCookie(&http.Cookie{Name: "fpc_lb", Value: "b2"})
	rec := httptest.NewRecorder()
	lb.ServeHTTP(rec, req)

	if got := rec.Header().Get("X-Backend"); got != "b" {
		t.Fatalf("sticky routed to %q", got)
	}
}

func TestSkipsUnhealthyBackend(t *testing.T) {
	a := backendServer("a")
	defer a.Close()
	b := backendServer("b")
	defer b.Close()
	lb := testLB(t, a, b)
	lb.backends[0].healthy.Store(false)

	for i := 0; i < 5; i++ {
		req := httptest.NewRequest(http.MethodGet, "http://panel.example/", nil)
		rec := httptest.NewRecorder()
		lb.ServeHTTP(rec, req)
		if got := rec.Header().Get("X-Backend"); got != "b" {
			t.Fatalf("routed to unhealthy backend: %q", got)
		}
	}
}

func TestNoHealthyBackendReturns503(t *testing.T) {
	a := backendServer("a")
	defer a.Close()
	lb := testLB(t, a)
	lb.backends[0].healthy.Store(false)

	rec := httptest.NewRecorder()
	lb.ServeHTTP(rec, httptest.NewRequest(http.MethodGet, "http://panel.example/", nil))

	if rec.Code != http.StatusServiceUnavailable {
		t.Fatalf("status = %d", rec.Code)
	}
}

func TestAdminIsLoopbackOnly(t *testing.T) {
	a := backendServer("a")
	defer a.Close()
	lb := testLB(t, a)
	lb.adminToken = "secret"

	req := httptest.NewRequest(http.MethodGet, "http://panel.example/__lb/health", nil)
	req.RemoteAddr = "203.0.113.10:1234"
	rec := httptest.NewRecorder()
	lb.ServeHTTP(rec, req)
	if rec.Code != http.StatusForbidden {
		t.Fatalf("remote admin status = %d", rec.Code)
	}

	req.RemoteAddr = "127.0.0.1:1234"
	rec = httptest.NewRecorder()
	lb.ServeHTTP(rec, req)
	if rec.Code != http.StatusOK {
		t.Fatalf("loopback admin status = %d", rec.Code)
	}
	if !strings.Contains(rec.Body.String(), "\"status\"") {
		t.Fatalf("unexpected health body: %s", rec.Body.String())
	}
}

func TestForwardsClientAddress(t *testing.T) {
	var seen string
	a := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		seen = r.Header.Get("X-Real-IP")
	}))
	defer a.Close()
	lb := testLB(t, a)

	req := httptest.NewRequest(http.MethodGet, "http://panel.example/", nil)
	req.RemoteAddr = "198.51.100.7:9999"
	lb.ServeHTTP(httptest.NewRecorder(), req)

	if seen != "198.51.100.7" {
		t.Fatalf("X-Real-IP = %q", seen)
	}
}
