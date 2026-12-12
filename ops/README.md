# NAVER LINE HRMS - Production Operations & Deployment Runbook

## 1. Server Stack (UAE Cloud VPS - Ubuntu LTS)
- PHP 8.3 FPM + extensions (`bcmath`, `pdo_mysql`, `mbstring`, `gd`, `intl`, `zip`, `redis`)
- MariaDB 10.11 LTS / 11.4 LTS (`utf8mb4_unicode_ci`)
- Redis Server
- Nginx ([hrms-api.conf](nginx/hrms-api.conf))
- Supervisor ([hrms-worker.conf](supervisor/hrms-worker.conf))

## 2. Laravel Scheduler Cron
Add under `www-data` crontab (`crontab -u www-data -e`):
```cron
* * * * * cd /var/www/hrms-api && php artisan schedule:run >> /dev/null 2>&1
```

## 3. Automated Daily Encrypted Backups
1. Generate a 64-byte random passphrase at `/etc/naver-line-backup.key` (`chmod 600`).
2. Add daily cron (`02:00 Asia/Dubai` = `22:00 UTC`):
```cron
0 22 * * * /var/www/ops/backup/backup-hrms.sh >> /var/log/hrms-backup.log 2>&1
```
3. Run monthly restore verification with [restore-verify.sh](backup/restore-verify.sh).
