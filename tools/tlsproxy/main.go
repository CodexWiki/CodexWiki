// CodexWiki 内置 TLS 终止代理
// TLS 1.3，优先 X25519MLKEM768（后量子），反代到本地 php -S
package main

import (
	"crypto/ecdsa"
	"crypto/elliptic"
	"crypto/rand"
	"crypto/tls"
	"crypto/x509"
	"crypto/x509/pkix"
	"encoding/pem"
	"fmt"
	"log"
	"math/big"
	"net"
	"net/http"
	"net/http/httputil"
	"net/url"
	"os"
	"path/filepath"
	"time"
)

func loadOrCreateCert(certPath, keyPath string) (tls.Certificate, error) {
	if _, err := os.Stat(certPath); err == nil {
		if _, err2 := os.Stat(keyPath); err2 == nil {
			return tls.LoadX509KeyPair(certPath, keyPath)
		}
	}

	key, err := ecdsa.GenerateKey(elliptic.P256(), rand.Reader)
	if err != nil {
		return tls.Certificate{}, err
	}

	tmpl := &x509.Certificate{
		SerialNumber: big.NewInt(time.Now().UnixNano()),
		Subject:      pkix.Name{CommonName: "CodexWiki", Organization: []string{"HXS"}, Country: []string{"CN"}},
		NotBefore:    time.Now().Add(-24 * time.Hour),
		NotAfter:     time.Now().Add(825 * 24 * time.Hour),
		KeyUsage:     x509.KeyUsageDigitalSignature | x509.KeyUsageCertSign,
		ExtKeyUsage:  []x509.ExtKeyUsage{x509.ExtKeyUsageServerAuth},
		IsCA:         true,
		BasicConstraintsValid: true,
		DNSNames:     []string{"localhost", "codexwiki.local"},
		IPAddresses:  []net.IP{net.ParseIP("127.0.0.1"), net.ParseIP("::1")},
	}

	der, err := x509.CreateCertificate(rand.Reader, tmpl, tmpl, &key.PublicKey, key)
	if err != nil {
		return tls.Certificate{}, err
	}

	if err := os.MkdirAll(filepath.Dir(certPath), 0755); err != nil {
		return tls.Certificate{}, err
	}
	certPEM := pem.EncodeToMemory(&pem.Block{Type: "CERTIFICATE", Bytes: der})
	if err := os.WriteFile(certPath, certPEM, 0644); err != nil {
		return tls.Certificate{}, err
	}
	keyDER, err := x509.MarshalECPrivateKey(key)
	if err != nil {
		return tls.Certificate{}, err
	}
	keyPEM := pem.EncodeToMemory(&pem.Block{Type: "EC PRIVATE KEY", Bytes: keyDER})
	if err := os.WriteFile(keyPath, keyPEM, 0600); err != nil {
		return tls.Certificate{}, err
	}
	return tls.Certificate{Certificate: [][]byte{der}, PrivateKey: key}, nil
}

func curveLabel(id tls.CurveID) string {
	switch id {
	case tls.X25519MLKEM768:
		return "X25519MLKEM768(后量子)"
	case tls.X25519:
		return "X25519(经典)"
	case tls.CurveP256:
		return "P-256(经典)"
	default:
		return fmt.Sprintf("CurveID(%d)", id)
	}
}

func main() {
	root := os.Getenv("CW_ROOT")
	if root == "" {
		root = "."
	}
	upstream := os.Getenv("CW_UPSTREAM")
	if upstream == "" {
		upstream = "http://127.0.0.1:8082"
	}
	listen := os.Getenv("CW_TLS_LISTEN")
	if listen == "" {
		listen = "0.0.0.0:8443"
	}

	certPath := filepath.Join(root, "Data/Keys/tls.crt")
	keyPath := filepath.Join(root, "Data/Keys/tls.key")

	cert, err := loadOrCreateCert(certPath, keyPath)
	if err != nil {
		log.Fatalf("证书准备失败: %v", err)
	}

	target, err := url.Parse(upstream)
	if err != nil {
		log.Fatalf("上游地址无效: %v", err)
	}

	proxy := httputil.NewSingleHostReverseProxy(target)
	// 上游是本机 http，不能走环境变量里的 HTTP_PROXY
	proxy.Transport = &http.Transport{Proxy: nil, MaxIdleConnsPerHost: 64}
	origDirector := proxy.Director
	proxy.Director = func(r *http.Request) {
		origDirector(r)
		// 让 PHP 端知道原始协议和客户端 IP
		r.Header.Set("X-Forwarded-Proto", "https")
		r.Header.Set("X-Forwarded-Host", r.Host)
		if ip, _, e := net.SplitHostPort(r.RemoteAddr); e == nil {
			r.Header.Set("X-Forwarded-For", ip)
		}
	}

	cfg := &tls.Config{
		Certificates: []tls.Certificate{cert},
		MinVersion:   tls.VersionTLS13,
		CurvePreferences: []tls.CurveID{
			tls.X25519MLKEM768, // 优先后量子混合
			tls.X25519,
			tls.CurveP256,
		},
		NextProtos: []string{"http/1.1"},
	}

	core := &http.Server{
		Addr:      listen,
		Handler:   proxy,
		TLSConfig: cfg,
		ErrorLog:  log.New(os.Stderr, "", 0),
	}

	ln, err := net.Listen("tcp", listen)
	if err != nil {
		log.Fatalf("监听 %s 失败: %v", listen, err)
	}

	fmt.Printf("CodexWiki TLS 代理已启动\n  监听  https://%s\n  上游  %s\n  曲线  X25519MLKEM768 → X25519 → P-256\n  套件  TLS_AES_256_GCM_SHA384 → TLS_AES_128_GCM_SHA256 → TLS_CHACHA20_POLY1305_SHA256\n", listen, upstream)

	tlsLn := tls.NewListener(ln, cfg)
	if err := core.Serve(tlsLn); err != nil {
		log.Fatalf("服务退出: %v", err)
	}
	_ = curveLabel
}
