package main

import (
	"context"
	"net/http"
	"net/http/httptest"
	"testing"
)

func TestRegistryRefreshReplacesBackends(t *testing.T) {
	registry := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		if r.Header.Get("X-LB-Token") != "secret" {
			t.Errorf("missing registry token")
		}
		w.Header().Set("Content-Type", "application/json")
		_, _ = w.Write([]byte(`{"backends":[{"name":"main","url":"http://127.0.0.1:8090"},{"name":"edge","url":"http://10.0.0.2:80"}]}`))
	}))
	defer registry.Close()

	lb, err := newLoadBalancer(&Config{
		Listen:        ":0",
		RegistryURL:   registry.URL,
		RegistryToken: "secret",
	})
	if err != nil {
		t.Fatal(err)
	}
	if err := lb.refreshRegistry(context.Background()); err != nil {
		t.Fatal(err)
	}

	backends := lb.currentBackends()
	if len(backends) != 2 || backends[1].Name != "edge" {
		t.Fatalf("unexpected backends: %+v", backends)
	}
}
