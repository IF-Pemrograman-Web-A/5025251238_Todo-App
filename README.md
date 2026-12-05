# To-Do Offline & Install
<img width="2318" height="1313" alt="Screenshot From 2026-11-17 15-08-44" src="https://github.com/user-attachments/assets/99597cce-49bd-4006-808f-2c86afb002e0" />

```
php -S localhost:8000
```
 
## Yang ditambahkan
 
* `manifest.json`: nama, `display: standalone`, `start_url`, dan ikon 192/512 (termasuk maskable) di `icons/`. Di-link dari `index.php` bersama `theme-color` dan `apple-touch-icon`.
* `offline.html`: halaman cadangan jika halaman belum pernah tersimpan di cache.
* Tombol **Install app** (`menubar.php`): tersembunyi sampai browser memicu `beforeinstallprompt`, lalu hilang setelah diklik atau app terpasang (`script.js`).
## Cache (`sw.js`)
 
* `install`: precache app shell (`offline.html`, `style.css`, `script.js`, `manifest.json`, ikon).
* `activate`: hapus cache versi lama.
* `fetch`, strategi per resource:
    * Halaman PHP: network-first, lalu salinan cache, lalu `offline.html`.
    * `uploads/`: cache-first (nama file acak, tidak berubah).
    * CSS, JS, ikon, manifest: stale-while-revalidate.
* Hanya request GET satu origin yang ditangani; POST tidak disentuh.
* Ubah `todo-vN` di `sw.js` setiap file yang di-precache berubah.
## Tes offline
 
1. Saat online, buka halaman **Personal** dan **Shared** sekali (halaman tersimpan saat dikunjungi).
2. DevTools → Application → Cache Storage: pastikan ada entri halaman selain precache.
3. Network → Offline, lalu refresh: halaman yang pernah dibuka tetap tampil.
Halaman yang belum pernah dibuka menampilkan `offline.html`. Form tambah, edit, dan hapus tidak berfungsi offline karena butuh server.

# REST API (E06)

File: `api.php`. Semua request dan response berformat JSON.

## Autentikasi (API Key)

Kirim header `X-API-Key`. Key demo: `key-andi` (user 1), `key-budi` (user 2), `key-citra` (user 3).

## Endpoint

| Method | URL | Fungsi | Sukses |
|---|---|---|---|
| GET | `/api.php/todos` | Daftar todo milik user (`?shared=1` untuk todo shared) | 200 |
| GET | `/api.php/todos/{id}` | Ambil satu todo | 200 |
| POST | `/api.php/todos` | Buat todo baru | 201 |
| PUT | `/api.php/todos/{id}` | Ganti seluruh todo | 200 |
| PATCH | `/api.php/todos/{id}` | Ubah sebagian todo | 200 |
| DELETE | `/api.php/todos/{id}` | Hapus todo | 204 |

Body (POST/PUT/PATCH): `text` (wajib untuk POST/PUT, maks 200), `done` (bool), `shared` (bool), `remind_at` (tanggal atau null), `alt` (teks).

## Kode error

| Kode | Kapan |
|---|---|
| 400 | Body bukan JSON yang valid |
| 401 | API key tidak ada atau salah |
| 403 | Mengakses / mengubah todo milik user lain |
| 404 | Endpoint, user, atau todo tidak ditemukan |
| 405 | Method tidak didukung di URL tersebut |
| 422 | Data tidak valid (text kosong, `done` bukan boolean, tanggal salah) |
| 500 | Kesalahan database |

## Contoh (curl)

```
curl -H "X-API-Key: key-andi" localhost:8000/api.php/todos
curl -X POST -H "X-API-Key: key-andi" -H "Content-Type: application/json" -d '{"text":"Belajar REST"}' localhost:8000/api.php/todos
curl -X PATCH -H "X-API-Key: key-andi" -H "Content-Type: application/json" -d '{"done":true}' localhost:8000/api.php/todos/1
curl -X DELETE -H "X-API-Key: key-andi" localhost:8000/api.php/todos/1
```
