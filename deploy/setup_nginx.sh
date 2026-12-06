#!/usr/bin/env bash
set -e
sudo cp /var/www/kutusconnect/deploy/nginx_kutusconnect.conf /etc/nginx/sites-available/kutusconnect
sudo ln -sf /etc/nginx/sites-available/kutusconnect /etc/nginx/sites-enabled/kutusconnect
sudo nginx -t
sudo systemctl reload nginx
curl -I http://localhost:8088/index.php
