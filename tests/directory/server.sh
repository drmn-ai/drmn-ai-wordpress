#!/usr/bin/env bash
set -euo pipefail
[[ "${RUNNER_ENVIRONMENT:-}" == github-hosted && "$PWD" == "$RUNNER_TEMP/directory" ]] || exit 2
site="$1"
echo '127.0.0.1 shop.example.test agent.example.test' | sudo tee -a /etc/hosts
openssl req -x509 -newkey rsa:2048 -nodes -days 1 -keyout key.pem -out cert.pem \
  -subj '/CN=shop.example.test' -addext 'subjectAltName=DNS:shop.example.test,DNS:agent.example.test' 2>/dev/null
command -v nginx || { sudo apt-get update -qq && sudo apt-get install -y -qq nginx; }
cat > nginx.conf <<CONF
events {}
http {
  access_log off;
  ssl_certificate $PWD/cert.pem;
  ssl_certificate_key $PWD/key.pem;
  server {
    listen 127.0.0.1:443 ssl;
    server_name shop.example.test;
    location / {
      proxy_set_header Host shop.example.test;
      proxy_pass http://127.0.0.1:8181;
    }
  }
  server {
    listen 127.0.0.1:443 ssl;
    server_name agent.example.test;
    location / {
      proxy_set_header Host shop.example.test;
      proxy_pass http://127.0.0.1:8181/identity/;
    }
  }
}
CONF
sudo nginx -c "$PWD/nginx.conf"
cat > router.php <<'PHP'
<?php
$_SERVER['HTTPS'] = 'on';
$_SERVER['SERVER_PORT'] = 443;
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ('/wp-admin/' === $path) {
    $path = '/wp-admin/index.php';
    $_SERVER['SCRIPT_NAME'] = $path;
}
if (is_file($_SERVER['DOCUMENT_ROOT'] . $path)) {
    if (str_ends_with($path, '.php')) {
        require $_SERVER['DOCUMENT_ROOT'] . $path;
        return true;
    }
    return false;
}
$_SERVER['SCRIPT_NAME'] = '/index.php';
require $_SERVER['DOCUMENT_ROOT'] . '/index.php';
PHP
PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8181 -t "$site" "$PWD/router.php" >server.log 2>&1 &
