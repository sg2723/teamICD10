# Deployment Guide - Team SynergyIQ Survey

## Prerequisites

- PHP 8.0+
- MySQL 5.7+
- Web server (Apache, Nginx, or similar)
- HTTPS enabled (required for secure admin access)

## Files Structure

```
/var/www/html/ (or your web root)
├── index.html
├── consent.html
├── survey.html
├── thank-you.html
├── methodology.html
├── results.html
├── results-public.html
├── admin.html
├── logo.PNG
├── css/
│   └── styles.css
├── js/
└── php/
    ├── database.sql
    ├── generate-password.php
    ├── api/
    │   ├── admin.php
    │   ├── get-stats.php
    │   └── submit-survey.php
    └── includes/
        └── config.php
```

## Step 1: Database Setup

1. **Create the database:**
   ```bash
   mysql -u root -p -e "CREATE DATABASE synergyiq_survey CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
   ```

2. **Import the schema:**
   ```bash
   mysql -u root -p synergyiq_survey < php/database.sql
   ```

3. **Create your admin user:**
   
   Option A - Using the password generator script:
   ```bash
   # Edit php/generate-password.php and run in browser, or use command line:
   php -r "echo password_hash('YOUR_PASSWORD', PASSWORD_DEFAULT) . PHP_EOL;"
   ```
   
   Option B - Insert directly into database:
   ```sql
   INSERT INTO admin_users (email, password_hash) VALUES 
   ('admin@yourdomain.com', '$2y$10$...hashed_password_here...');
   ```
   
   Replace `$2y$10$...` with the hash generated above.

## Step 2: Configure Database Connection

Edit `php/includes/config.php` and update the credentials:

```php
define('DB_HOST', 'localhost');        // Your MySQL host
define('DB_NAME', 'synergyiq_survey'); // Your database name
define('DB_USER', 'your_db_user');     // Your MySQL username
define('DB_PASS', 'your_db_password');  // Your MySQL password
```

## Step 3: Configure HTTPS (Required for Admin)

For Apache, ensure SSL is enabled and add to your virtual host:

```apache
<VirtualHost *:443>
    ServerName yourdomain.com
    DocumentRoot /var/www/html
    
    SSLEngine on
    SSLCertificateFile /etc/ssl/certs/yourcert.crt
    SSLCertificateKeyFile /etc/ssl/private/yourkey.key
    
    # Enable secure cookies
    Header always edit Set-Cookie ^(.*)$ "$1; Secure; HttpOnly; SameSite=Lax"
</VirtualHost>
```

## Step 4: Test the Application

1. **Public pages:**
   - Visit `https://yourdomain.com/` - Main page
   - Visit `https://yourdomain.com/survey.html` - Take a test survey
   - Visit `https://yourdomain.com/results-public.html` - View public results

2. **Admin access:**
   - Visit `https://yourdomain.com/admin.html`
   - Login with your admin credentials

## Step 5: Verify Functionality

### Test Survey Submission:
1. Fill out the survey without touching the 1-5 questions (they have default values)
2. Submit the survey
3. Check that it saves to the database

### Test Admin:
1. Login to admin panel
2. Check "All Responses" tab shows the submission
3. Test filters (university, field, etc.)
4. Test Export CSV

### Test Results:
1. Visit results-public.html
2. Verify it shows data from the database (not placeholders)

## Security Notes

1. **Never commit config.php** - Add it to .gitignore
2. **Use strong passwords** - Minimum 12 characters
3. **Keep PHP updated** - Especially security patches
4. **Enable HTTPS** - Required for secure session cookies
5. **Restrict admin access** - Consider IP whitelisting in .htaccess

## Troubleshooting

### "Database connection failed" error:
- Check DB credentials in config.php
- Ensure MySQL user has permissions: `GRANT ALL ON synergyiq_survey.* TO 'user'@'localhost';`

### "Invalid credentials" on admin login:
- Verify admin user exists in database
- Check password hash was generated correctly

### CORS errors:
- If frontend and API are on different subdomains, update CORS in config.php:
  ```php
  $allowedOrigin = 'https://yourdomain.com'; // Not '*' when using credentials
  ```

### Logo not showing:
- Check file is `logo.PNG` (uppercase) - case-sensitive systems require exact match

## Support

For issues, check:
1. PHP error logs (`/var/log/php_errors.log` or similar)
2. Web server error logs
3. MySQL error logs
4. Browser console (F12) for JavaScript errors
