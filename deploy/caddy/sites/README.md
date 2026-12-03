Um arquivo `.caddy` por site WordPress hospedado no mesmo servidor (ver deploy/README.md, seção "Sites WordPress").
Exemplo (`exemplo.caddy`):

```
exemplo.com.br, www.exemplo.com.br {
	encode zstd gzip
	reverse_proxy wp-exemplo:80
}
```
