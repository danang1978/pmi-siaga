# SIAGA JATENG — SIM-SDM & Penugasan Relawan PMI Provinsi Jawa Tengah

Aplikasi web Full-Stack **SIM-SDM & Penugasan Relawan** untuk PMI Provinsi Jawa Tengah & 35 Kab/Kota (PHP 8.2+ Native, PDO MySQL/MariaDB, Composer, Tailwind CSS, Alpine.js).

## Panduan Deploy di Server aaPanel (Ubuntu / Linux)

1. **Clone Repository ke Direktori Website aaPanel**
   ```bash
   cd /www/wwwroot/domain-anda.com
   git clone https://github.com/danang1978/pmi-siaga.git .
   ```
   *(Untuk update selanjutnya cukup jalankan `git pull origin main`)*

2. **Atur Running Directory di aaPanel**
   - Buka **Website → Settings → Site directory**
   - Ubah **Running directory** menjadi `/public`

3. **Install Dependensi Composer**
   ```bash
   composer install --no-dev --optimize-autoloader
   ```

4. **Konfigurasi `.env`**
   ```bash
   cp .env.example .env
   nano .env
   ```
   Sesuaikan `APP_URL`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, serta kredensial WhatsApp Gateway.

5. **Import Database**
   Jalankan berurutan via phpMyAdmin atau CLI MySQL/MariaDB:
   - `database/schema.sql`
   - `database/seed.sql`
   - `database/sync_all_migrations.sql`
   - *(Opsional untuk data dummy konten)* `database/seed_dummy_konten.sql`

6. **Izin Direktori Upload & Storage**
   ```bash
   mkdir -p public/uploads/ktp public/uploads/profil public/uploads/presensi public/uploads/laporan public/uploads/mutasi public/uploads/kop public/uploads/berita public/uploads/literasi/covers storage/dompdf_fonts
   chown -R www:www public/uploads storage
   chmod -R 775 public/uploads storage
   ```
