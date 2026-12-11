# Mockup tampilan "B · Bersih & Lapang" (disetujui 11 Des 2026, revisi: logo dan aksen biru)

Sumber markup dari kanvas desain. Berkas `.dc.html` memakai format kanvas (`<x-dc>`, `<sc-for>`, `<dc-import>`, `{{...}}`),
jadi **bukan** untuk dijalankan langsung: jadikan acuan visual dan ukuran, lalu terjemahkan ke komponen React + Tailwind.

| Berkas | Halaman aplikasi |
|---|---|
| BilahAtas.dc.html | Komponen bilah atas (AppLayout): logo, navigasi per peran, notifikasi, avatar, tombol menu < 1024px |
| Masuk.dc.html | Halaman masuk sekaligus landing |
| Dasbor.dc.html | Dasbor (contoh Dewan Pengawas; peran lain memakai susunan yang sama) |
| Penugasan.dc.html | Daftar penugasan (tab status, cari, filter unit, tabel, paginasi) |
| Penugasan-Detail.dc.html | Detail penugasan: panel folder, unggah, tabel berkas, tindak lanjut, tim auditor |
| Persetujuan.dc.html | H-09: rincian pengajuan + form keputusan 2FA, keadaan kosong |
| Log-Audit.dc.html | H-11: kartu status, filter, tabel padat dengan rincian |
| Baca-Saja.dc.html | H-10: penampil baca saja ber-watermark + kartu "Tentang akses ini" |
| Verifikasi.dc.html | Pola halaman sederhana: verifikasi/pasang 2FA, pernyataan kerahasiaan, akses belum diberi, galat |

Responsif (lihat aturan `@media` di `<helmet>` tiap berkas):
- < 1024px: navigasi desktop disembunyikan, tombol menu (hamburger) tampil; padding samping 24px.
- < 768px: tabel diganti kartu bertumpuk (`.desk` / `.hp`), panel folder jadi `<select>`, tombol aksi selebar penuh,
  padding samping 16px, H1 24px, padding kartu 16px. Log audit tetap tabel dengan scroll horizontal di dalam kartu.

Revisi 11 Des 2026:
- Logo: `prd/mockup/logo/logo.png` (PNG transparan 375×375). Di mockup dirujuk sebagai `/_blob/0956…` (alamat aset kanvas);
  di aplikasi pakai berkas logo itu. Bilah atas 36×36 px dengan alt "Logo Yayasan Vidatra"; landing 72×72 px di atas chip.
- Aksen diganti ke biru logo: aksen #003399, hover/tautan #002A80, tautan hover #001F5C, tint #E8EEFA.
- Select/dropdown: `appearance: none`, padding kanan 40px (kiri 14px), ikon chevron 16px di kanan 14px, di tengah vertikal.
