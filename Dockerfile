FROM php:8.2-apache

RUN docker-php-ext-install mysqli

# สร้างพื้นที่เก็บ Session ใหม่
RUN mkdir -p /var/lib/checkin-sessions-v2 \
    && chown www-data:www-data /var/lib/checkin-sessions-v2 \
    && chmod 700 /var/lib/checkin-sessions-v2

# ตั้งค่าความปลอดภัย PHP Session
RUN printf '%s\n' \
    'session.name = CHECKINSESSIDV2' \
    'session.save_path = "/var/lib/checkin-sessions-v2"' \
    'session.use_strict_mode = 1' \
    'session.use_only_cookies = 1' \
    'session.cookie_secure = 1' \
    'session.cookie_httponly = 1' \
    'session.cookie_samesite = Lax' \
    'session.cookie_lifetime = 0' \
    'display_errors = Off' \
    'log_errors = On' \
    'expose_php = Off' \
    > /usr/local/etc/php/conf.d/checkin-security.ini

# ปิดการเข้าถึงไฟล์เชื่อมต่อฐานข้อมูลโดยตรง
RUN printf '%s\n' \
    '<FilesMatch "^(db|firebase|test_db|test_firebase)\.php$">' \
    '    Require all denied' \
    '</FilesMatch>' \
    > /etc/apache2/conf-available/checkin-private.conf \
    && a2enconf checkin-private

# คัดลอกเฉพาะไฟล์ที่เว็บไซต์ใช้งาน
COPY *.php logo.png /var/www/html/
