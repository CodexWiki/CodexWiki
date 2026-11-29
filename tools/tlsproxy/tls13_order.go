// CodexWiki TLS 1.3 套件顺序
//
// Go 标准库不开放 TLS 1.3 套件配置（tls.Config.CipherSuites 只作用于
// TLS 1.0–1.2），服务端固定按内部 defaultCipherSuitesTLS13 的顺序选。
// 这里只调整顺序：AES-256-GCM 优先，保留 AES-128-GCM / ChaCha20 作为回退，
// 不删除任何套件，因此不支持 256 的客户端仍可正常握手。
//
// 注意：这是对标准库内部变量的 linkname 引用，不是公开 API。
// 升级 Go 版本时需要重新确认 crypto/tls/defaults.go 中该变量仍然存在。
package main

import (
	"crypto/tls"
	_ "unsafe"
)

//go:linkname tls13CipherSuites crypto/tls.defaultCipherSuitesTLS13
var tls13CipherSuites []uint16

// 客户端把 ChaCha20 排在 AES 前面、或机器没有 AES 硬件时，服务端会改用
// defaultCipherSuitesTLS13NoAES；这里同样把 AES-256 放到第一位。
//
//go:linkname tls13CipherSuitesNoAES crypto/tls.defaultCipherSuitesTLS13NoAES
var tls13CipherSuitesNoAES []uint16

func init() {
	tls13CipherSuites = []uint16{
		tls.TLS_AES_256_GCM_SHA384,
		tls.TLS_AES_128_GCM_SHA256,
		tls.TLS_CHACHA20_POLY1305_SHA256,
	}
	tls13CipherSuitesNoAES = []uint16{
		tls.TLS_AES_256_GCM_SHA384,
		tls.TLS_AES_128_GCM_SHA256,
		tls.TLS_CHACHA20_POLY1305_SHA256,
	}
}
