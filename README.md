# Sistem Peminjaman Barang

Aplikasi web berbasis PHP Native untuk mengelola peminjaman barang dengan 3 role: Peminjam, Petugas, dan Admin.

## Fitur

### Role-based Access Control
- **Peminjam**: Melihat barang, mengajukan permintaan peminjaman, melihat status peminjaman
- **Petugas**: Menyetujui/menolak permintaan peminjaman, melihat statistik
- **Admin**: Mengelola barang, melihat log aktivitas, mengelola user

### Fitur Utama
- ✅ Sistem autentikasi dengan remember me
- ✅ Dashboard berdasarkan role
- ✅ Manajemen barang dengan upload gambar
- ✅ Sistem peminjaman dengan approval workflow
- ✅ Notifikasi in-app real-time
- ✅ Sistem denda keterlambatan
- ✅ Log aktivitas lengkap
- ✅ Dark mode UI dengan Tailwind CSS
- ✅ Responsive design
- ✅ Pagination dan search/filter

## Requirements

- PHP 7.4+ atau 8.x
- MySQL/MariaDB
- Web server (Apache/Nginx)
- Ekstensi PHP: PDO, GD, mbstring

## Instalasi

### 1. Clone/Download Repository
```bash
git clone <repository-url>
cd RentItem
```

### 2. Database Setup
Import file SQL ke database Anda:
```sql
mysql -u username -p database_name < database.sql
```

### 3. Konfigurasi Database
Edit file `config/database.php` sesuai dengan konfigurasi database Anda:
```php
define('DB_HOST', 'localhost');
define('DB_NAME', 'rent_item_system');
define('DB_USER', 'your_username');
define('DB_PASS', 'your_password');
```

### 4. Folder Permissions
Pastikan folder berikut dapat ditulis oleh web server:
- `uploads/items/`
- `logs/`

```bash
chmod 755 uploads/items/
chmod 755 logs/
```

### 5. Web Server Configuration

#### Apache
Tambahkan ke `.htaccess`:
```apache
RewriteEngine On
RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{REQUEST_FILENAME} !-d
RewriteRule ^(.*)$ index.php [QSA,L]
```

#### Nginx
Tambahkan ke konfigurasi server:
```nginx
location / {
    try_files $uri $uri/ /index.php?$query_string;
}
```

## Default Account

**Admin Default:**
- Username: `admin`
- Password: `admin123`
- Role: Admin

> ⚠️ **Penting**: Ganti password default setelah login pertama kali!

## Struktur Folder

```
RentItem/
├── config/                 # Konfigurasi database dan aplikasi
├── includes/              # Fungsi-fungsi helper
├── assets/
│   ├── css/              # File CSS
│   ├── js/               # File JavaScript
│   └── images/           # Gambar statis
├── uploads/
│   └── items/            # Upload gambar barang
├── logs/                 # File log aplikasi
├── database.sql          # Struktur database
├── index.php             # Entry point
├── login.php             # Halaman login
├── register.php          # Halaman registrasi
├── dashboard.php         # Dashboard utama
├── manage_items.php      # Manajemen barang (Admin)
├── approve_requests.php  # Persetujuan peminjaman (Petugas)
├── my_borrows.php        # Barang pinjaman (Peminjam)
├── logs.php              # Log aktivitas (Admin)
├── profile.php           # Profil user
├── logout.php            # Logout
└── README.md             # Dokumentasi
```

## Cara Penggunaan

### 1. Registrasi User Baru
- Buka halaman registrasi (`register.php`)
- User baru akan otomatis mendapatkan role "Peminjam"
- Admin dapat mengubah role user langsung di database

### 2. Admin Setup
- Login sebagai admin
- Tambahkan kategori dan barang melalui menu "Kelola Barang"
- Upload gambar barang untuk tampilan yang lebih baik

### 3. Alur Peminjaman
1. **Peminjam** mengajukan permintaan peminjaman
2. **Petugas** menerima notifikasi dan menyetujui/menolak
3. **Peminjam** menerima notifikasi status
4. **Peminjam** dapat mengembalikan barang setelah selesai
5. Sistem otomatis menghitung denda jika terlambat

### 4. Manajemen Role
Untuk mengubah role user (menjadi petugas atau admin):
```sql
UPDATE users SET role = 'petugas' WHERE username = 'username';
UPDATE users SET role = 'admin' WHERE username = 'username';
```

## Fitur Teknis

### Security
- Password hashing dengan bcrypt
- CSRF protection
- SQL injection prevention dengan prepared statements
- XSS protection dengan htmlspecialchars
- Session management yang aman

### Performance
- Pagination untuk data besar
- Optimasi query dengan indexes
- Caching gambar yang diupload

### Notifikasi
- Real-time notification system
- Email notification (dapat ditambahkan)
- Activity logging

## Troubleshooting

### Common Issues

1. **Database Connection Error**
   - Pastikan konfigurasi database di `config/database.php` benar
   - Pastikan MySQL/MariaDB service berjalan

2. **Upload Gambar Gagal**
   - Pastikan folder `uploads/items/` ada dan writable
   - Periksa ukuran maksimal file (default 5MB)

3. **Session Issues**
   - Pastikan PHP session path writable
   - Cek konfigurasi `session.save_path` di php.ini

4. **CSS/JS Not Loading**
   - Pastikan file CSS dan JS ada di folder `assets/`
   - Cek file permissions

### Debug Mode
Aktifkan error reporting di `config/config.php`:
```php
error_reporting(E_ALL);
ini_set('display_errors', 1);
```

## Kontribusi

1. Fork repository
2. Create feature branch
3. Commit changes
4. Push to branch
5. Create Pull Request

## License

MIT License - feel free to use this project for learning or commercial purposes.

## Support

Jika mengalami masalah atau memiliki pertanyaan:
1. Cek troubleshooting guide di atas
2. Lihat log error di folder `logs/`
3. Create issue di repository

## Changelog

### v1.0.0
- Initial release
- Basic CRUD operations
- Role-based access control
- Notification system
- Dark mode UI
- Mobile responsive design
