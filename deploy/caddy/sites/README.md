Um arquivo `.caddy` por endereço extra no servidor, criado pelos scripts (não versionados):

- `<nome>.caddy` — site WordPress, criado por `deploy/wordpress/novo-site.sh`;
- `_portainer.caddy` — Portainer, criado por `deploy/portainer/ativar.sh`.

Formato de um site WordPress (`exemplo.caddy`), caso precise criar ou ajustar à mão:

```
www.exemplo.com.br {
	redir https://exemplo.com.br{uri} permanent
}

exemplo.com.br {
	encode zstd gzip
	request_body {
		max_size 64MB
	}
	reverse_proxy wp-exemplo:80 {
		header_down -Server
	}
}
```

Depois de mudar algo aqui, recarregar o Caddy (comando em `deploy/README.md`, seção 9).
