# Mulai Menjalankan Alwasim Voting Digital di XAMPP

Panduan ini untuk menjalankan project secara lokal di Windows menggunakan XAMPP.

## 1. Lokasi folder

Pastikan folder project berada tepat di:

```text
C:\xampp\htdocs\Alwasim_Voting_Digital\
```

Di dalam folder tersebut harus terlihat `index.php`, `login.php`, `config/`, `database/`, `assets/`, dan `docs/`. Hindari struktur folder bersarang seperti `Alwasim_Voting_Digital\Alwasim_Voting_Digital\`.

## 2. Jalankan layanan XAMPP

Buka XAMPP Control Panel, lalu klik **Start** pada Apache dan MySQL. Keduanya harus menunjukkan status **Running**.

## 3. Buat database khusus project ini

Buka `http://localhost/phpmyadmin`, pilih tab **Import**, lalu pilih file `database/schema.sql` dari folder project. File tersebut membuat database baru bernama `alwasim_voting_digital`. Jangan mengganti nama database atau mengimpor schema ini ke database lama yang berisi data penting.

## 4. Buat konfigurasi koneksi lokal

Di VS Code, salin file:

```text
config/database.local.example.php
```

menjadi:

```text
config/database.local.php
```

Contoh file sudah menggunakan pengaturan standar XAMPP: host `127.0.0.1`, port `3306`, database `alwasim_voting_digital`, username `root`, dan password kosong. Jika MySQL Anda memakai password, isikan password itu di `database.local.php`. Ganti nilai `integrity_key` dengan secret acak pribadi. Anda dapat membuatnya melalui terminal PowerShell dengan perintah `([guid]::NewGuid().ToString('N') + [guid]::NewGuid().ToString('N'))`, lalu salin hasilnya di antara tanda kutip pada `integrity_key`. File `database.local.php` bersifat lokal dan tidak boleh diunggah ke repository publik.

## 5. Buka aplikasi

Akses alamat berikut di browser:

```text
http://localhost/Alwasim_Voting_Digital/
```

Halaman utama akan mengarahkan pengguna ke halaman login.

## 6. Akun demo

| Peran | Username | Password |
|---|---|---|
| Administrator | `admin` | `admin123` |
| Pemilih | `voter1` | `voter123` |

Gunakan akun tersebut hanya untuk demonstrasi lokal. Ganti atau nonaktifkan akun demo sebelum aplikasi dipasang di server yang dapat diakses orang lain.

## 7. Jika muncul pesan error

- **The application could not connect to its database:** periksa MySQL sudah Running, nama database, username, dan password di `config/database.local.php`.
- **could not find driver:** aktifkan ekstensi `pdo_mysql` pada `php.ini` XAMPP, lalu restart Apache.
- **Object not found / 404:** pastikan nama folder dan URL sama persis dengan `Alwasim_Voting_Digital`.
- **Access denied for user:** sesuaikan password MySQL lokal Anda; jangan mengubah akun database lama tanpa memahami dampaknya.

## Catatan keamanan

Project ini merupakan prototipe akademis. Gunakan data pemilih fiktif ketika pengujian. Jangan gunakan untuk pemilu publik atau keputusan berisiko tinggi.
