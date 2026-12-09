# Sistem Absensi SMKS Nurul Amalia

Sistem absensi siswa menggunakan ESP32-S3, RFID, Laravel, PostgreSQL, dan WhatsApp. Firmware tetap mengirim request `POST /api/v1/absensi` seperti sebelumnya. Laravel menyimpan data absensi dan foto, lalu memasukkan notifikasi ke antrean agar proses scan tidak menunggu gateway WhatsApp.

## Arsitektur

```text
ESP32-S3 + RFID
    | POST /api/v1/absensi (rfid_uid, image_data, device_id)
    v
Laravel API -----> PostgreSQL aplikasi
    |               foto JPEG -> folder host FOTO_HOST_PATH
    |               SendWaAbsensiJob -> jobs table
    v
Queue worker (satu proses, jeda acak 3-8 detik)
    |
    v
Evolution API v2.3.8 ---- PostgreSQL 15
                          Redis 7
    |
    v
WhatsApp orang tua
```

Baileys lama tetap ada dan dapat diaktifkan lewat Docker Compose profile `legacy-wa`. Driver default adalah Evolution API. Sistem mengirim notifikasi individual dari absensi; tidak ada fitur broadcast massal.

## Container

| Service | Fungsi | Port host |
|---|---|---|
| `app` | Laravel API dan dashboard | `APP_PORT`, `APP_HTTPS_PORT` |
| `queue-worker` | Menjalankan job notifikasi WhatsApp satu per satu | tidak dipublikasikan |
| `db` | PostgreSQL aplikasi | internal Docker |
| `evolution-api` | Gateway WhatsApp self-hosted | internal Docker |
| `evolution-db` | Metadata Evolution API | internal Docker |
| `evolution-redis` | Cache Evolution API | internal Docker |
| `wa-gateway` | Gateway Baileys lama, hanya dengan profile | `3001` |

Evolution API dipatok ke image `evoapicloud/evolution-api:v2.3.8`. Instance dan sesi persisten berada di volume Docker `evolution_instances` dan database Evolution. WhatsApp Business maupun WhatsApp biasa dapat dicoba sebagai perangkat tertaut melalui QR Evolution; keberhasilan pairing tetap bergantung pada aplikasi dan kebijakan WhatsApp.

## Instalasi Docker

Jalankan dari folder `laravel-api`:

```bash
cp .env.example .env
```

Edit `.env` sebelum menjalankan Compose:

- Set `APP_URL` ke alamat LAN server, misalnya `http://192.168.1.10`.
- Isi `APP_KEY` dengan key Laravel baru. Jika kosong, entrypoint akan membuat key dan meneruskannya ke app serta worker.
- Ganti `DB_PASSWORD` dan `EVOLUTION_DB_PASSWORD` dengan password database yang kuat.
- Ganti `EVOLUTION_API_KEY` dengan nilai acak panjang. Key ini dipakai bersama oleh Laravel dan Evolution API.
- Atur `FOTO_HOST_PATH` ke direktori foto yang ingin dipakai.

Contoh membuat key acak dengan PHP:

```bash
php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
```

Kemudian bangun dan jalankan service:

```bash
docker compose up -d --build
docker compose ps
```

Compose menyiapkan aplikasi, dua database, Redis, Evolution API, dan worker. Evolution API tidak membuka port ke jaringan host; pairing dilakukan melalui panel Laravel. Migrasi Laravel yang sudah tersedia membuat tabel antrean `jobs`, sehingga tidak ada perubahan skema database absensi.

## Menyambungkan WhatsApp

Buat instance dan minta QR dari Evolution API:

```bash
docker compose exec app php artisan wa:setup
```

Masuk ke dashboard menggunakan akun admin dan buka halaman Koneksi WhatsApp dari kartu status di sidebar. QR yang baru dibuat akan tampil selama satu menit; jika sudah kedaluwarsa, pilih **Tampilkan QR** untuk meminta yang baru. Di WhatsApp pada ponsel, buka **Perangkat tertaut** > **Tautkan perangkat**, lalu scan QR. Langkah yang sama berlaku untuk aplikasi WhatsApp Business maupun WhatsApp biasa.

Status koneksi dapat diperiksa dari kartu sidebar atau halaman Koneksi WhatsApp. Gunakan tombol putuskan koneksi jika perlu mengulang pairing. Perintah setup tidak menghapus instance atau sesi yang sudah tersimpan.

Untuk menguji pesan teks dan foto JPEG yang bisa dibaca container:

```bash
docker compose exec app php artisan wa:test 081234567890 --gambar=/data/foto/uji.jpg
```

Jika opsi `--gambar` tidak diberikan, command hanya mengirim pesan teks. Path foto boleh berupa path relatif di disk `foto` atau path file yang dapat dibaca di dalam container. Kemudian lihat worker:

```bash
docker compose logs -f queue-worker
```

Terakhir, scan kartu RFID dari ESP32 dan pastikan respons endpoint absensi tetap sukses, record masuk ke database, job diproses worker, dan foto beserta caption diterima nomor tujuan.

### Memakai Baileys lama

Atur `WA_DRIVER=legacy-baileys`, lalu jalankan servicenya dengan profile:

```bash
docker compose --profile legacy-wa up -d --build wa-gateway
docker compose up -d --build app queue-worker
```

Endpoint Node.js lama dan volume sesi `wa_session` tetap digunakan oleh driver ini. Untuk pairing, halaman koneksi menautkan ke gateway lama pada port 3001. Kembalikan `WA_DRIVER=evolution` untuk memakai Evolution API.

## Variabel lingkungan

Compose menggunakan `laravel-api/.env`. Variabel penting:

| Variabel | Kegunaan |
|---|---|
| `WA_DRIVER` | `evolution` (default) atau `legacy-baileys` |
| `EVOLUTION_API_KEY` | API key yang sama untuk Evolution API dan Laravel; jangan commit nilai aktual |
| `EVOLUTION_API_URL` | URL internal Laravel ke Evolution API, default `http://evolution-api:8080` |
| `EVOLUTION_INSTANCE` | Nama instance, default `absensi` |
| `EVOLUTION_DB_PASSWORD` | Password database Evolution |
| `WA_MIN_DELAY_MS` | Jeda minimum antar job, default `3000` |
| `WA_MAX_DELAY_MS` | Jeda maksimum antar job, default `8000` |
| `FOTO_HOST_PATH` | Direktori foto di host, default `./storage-foto` |
| `FOTO_DISK_ROOT` | Direktori foto di container, gunakan `/data/foto` |
| `ABSENSI_MAX_PHOTO_BYTES` | Ukuran maksimum JPEG hasil decode, default `5242880` byte |
| `DB_QUEUE_RETRY_AFTER` | Waktu lock queue, Compose mengatur `180` detik |

`WA_GATEWAY_URL` hanya dipakai driver Baileys lama. `WA_GATEWAY_PUBLIC_URL` opsional untuk alamat browser gateway lama jika host tidak dapat diturunkan dari request.

## Penyimpanan dan privasi foto

Foto dari `image_data` diperiksa sebagai base64, harus memiliki header JPEG `FF D8`, dan dibatasi oleh `ABSENSI_MAX_PHOTO_BYTES`. File disimpan dengan bentuk path relatif:

```text
absensi/YYYY/MM/DD/{uuid}.jpg
```

Database hanya menyimpan path relatif di kolom `foto_masuk` dan `foto_keluar`. Laravel men-stream gambar melalui route yang membutuhkan autentikasi; foto ini tidak dipublikasikan lewat `storage:link`. Path host dapat diganti kapan saja lewat `FOTO_HOST_PATH` selama isi folder ikut dipindahkan. Contoh:

```env
# Windows / Docker Desktop
FOTO_HOST_PATH=D:/absensi-foto

# Linux
FOTO_HOST_PATH=/mnt/hdd/absensi-foto
```

Pastikan Docker dapat menulis ke direktori tersebut. Entrypoint membuat folder `/data/foto` dan mencoba mengatur izin tulis untuk user web. Backup folder foto bersama backup database aplikasi; backup database Evolution dan volume `evolution_instances` agar data pairing dapat dipulihkan. Foto lama yang tersimpan di `storage/app/public` tidak dipindah otomatis; route foto masih menyediakan fallback baca untuk path lama.

Pembersihan foto bersifat manual dan nonaktif jika opsi hari tidak diberikan:

```bash
docker compose exec app php artisan foto:bersihkan --hari=90
```

Command tersebut menghapus foto di disk `foto` yang tanggal foldernya lebih lama dari batas hari yang diminta.

## API absensi ESP32

Format request firmware tetap:

```json
{
  "rfid_uid": "AABBCCDD",
  "image_data": "<base64-jpeg>",
  "device_id": "R1"
}
```

Endpoint `POST /api/v1/absensi` tetap melakukan pencatatan masuk/keluar dan mengembalikan format respons yang sama. Notifikasi WA dimasukkan ke job database dan dikirim setelah request selesai. Jika pengiriman WA gagal, worker melakukan retry dengan backoff; absensi tersimpan tidak dibatalkan. Dengan satu worker, jeda acak default 3-8 detik membatasi laju pengiriman. Pada 1.500 notifikasi per hari, jeda saja memakai sekitar 1,25-3,33 jam per hari, ditambah waktu proses gateway. Semua foto tetap dikirim bersama caption.

## Risiko dan operasional

Evolution API menggunakan integrasi WhatsApp tidak resmi pada mode Baileys. Ada risiko akun atau nomor dibatasi oleh WhatsApp. Gunakan satu nomor testing, hindari pola pengiriman yang tidak wajar, dan pantau status koneksi serta `docker compose logs -f queue-worker evolution-api`. Jangan membagikan API key, QR pairing, atau volume sesi. Jangan menambahkan pengiriman massal ke sistem ini.

## Perangkat keras

| Komponen | Keterangan |
|---|---|
| ESP32-S3 WROOM CAM | Modul kamera dan WiFi |
| RFID RC522 | Reader RFID 13.56 MHz |
| Kartu RFID MIFARE 1K | Satu kartu per siswa |
| Buzzer aktif 5V | Umpan balik status scan |

Wiring RC522 ke ESP32-S3: SS/SDA GPIO 2, SCK GPIO 1, MOSI GPIO 3, MISO GPIO 46, RST GPIO 45, daya 3.3V dan GND. Buzzer aktif menggunakan GPIO 14 secara default.

Firmware berada di file `espcam32s3-base64-api.ino` di root proyek. Ubah SSID, password WiFi, alamat server Laravel, dan `device_id` di sketch sebelum flash. Library Arduino yang diperlukan adalah MFRC522, ArduinoJson, dan paket board ESP32 dari Espressif.
