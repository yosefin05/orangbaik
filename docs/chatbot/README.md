# Knowledge Base Chatbot OrangBaik

Dokumen ini menyertai `knowledge-base-orangbaik.csv`, berisi 40 entri awal yang dapat diimpor melalui dashboard package Laravel Chatbot.

## Cara impor

1. Login ke `/chatbot-admin/login` menggunakan akun admin chatbot yang sudah dibuat.
2. Buka menu **Questionnaires**.
3. Gunakan fitur **Import CSV**.
4. Pilih `docs/chatbot/knowledge-base-orangbaik.csv`.
5. Aktifkan opsi pembuatan kategori yang belum ada (jika ditampilkan).
6. Setelah impor, periksa kategori, jawaban, status aktif, dan lakukan uji pertanyaan dari halaman publik Pusat Bantuan.

Impor package menggunakan header:
`question,answer,keywords,category,status,sort_order`.
Baris dengan pertanyaan yang sama akan diperbarui (*updateOrCreate*), bukan digandakan.

## Cakupan dan asal materi

Entri disusun dari materi yang bisa diperiksa di repository OrangBaik:
- `README.md`: layanan utama, kanal pembayaran yang didokumentasikan, fundraiser/referral, kalkulator zakat, dan fitur dashboard.
- `database/seeders/FaqSeeder.php`: FAQ yang sudah ada.
- `database/seeders/SyaratKetentuanSeeder.php`: ketentuan umum, donasi, campaign, dan kewajiban pengguna.
- `routes/web.php` dan halaman terkait: keberadaan halaman kalkulator zakat, donasi, instruksi pembayaran, riwayat donasi, kwitansi, dan pusat bantuan.
- `resources/views/pages/pusat-bantuan.blade.php`: kanal kontak resmi yang ditampilkan.

## Batasan penting

- Dataset ini adalah **knowledge base untuk chatbot rule-based**, bukan pelatihan ulang model bahasa besar.
- Konfigurasi repository saat ini menetapkan `engine = rule_based`. Package `sakibulrasel/laravel-chatbot` versi yang dipakai menyediakan pencocokan pertanyaan, kategori, import/export CSV, riwayat, analytics, dan antrean pertanyaan yang belum terjawab; dokumentasi package menyebut AI driver sebagai pengembangan mendatang.
- Karena mesin pencocokan berbasis kecocokan teks/kata kunci, variasi kalimat dan typo belum dijamin dipahami seperti AI generatif. Tambahkan variasi istilah sebagai keyword dan uji pertanyaan nyata dari log unanswered.
- Jangan menambah nominal zakat tahunan, nisab rupiah, biaya admin, rekening, SLA baru, kebijakan refund, atau janji pencairan tanpa verifikasi kebijakan resmi yang berlaku.
- Jawaban zakat dalam dataset bersifat edukasi umum. Perbedaan pendapat fikih dan kasus personal perlu diarahkan kepada amil/ahli zakat yang kompeten.
- Ketersediaan metode pembayaran mengikuti pilihan yang benar-benar muncul di halaman pembayaran saat transaksi.
- Untuk status transaksi pribadi, AI tidak boleh mengklaim dapat mengecek atau mengubah status kecuali kelak ada integrasi resmi yang terotorisasi.

## Hal yang perlu divalidasi pengelola sebelum publikasi

1. Pastikan nama badan hukum dan dokumen legalitas yang hendak ditampilkan masih sesuai dokumen resmi terbaru.
2. Pastikan daftar payment gateway/kanal yang tampil di produksi sama dengan yang disebutkan dalam materi.
3. Pastikan alur serta SLA transfer manual masih berlaku.
4. Pastikan aturan campaign tidak mencapai target, pencairan, biaya operasional, dan pembatalan sesuai kebijakan tertulis terbaru.
5. Pastikan halaman riwayat donasi dan akses e-kwitansi sesuai perilaku produksi.

Jangan mengimpor data ini ke produksi sebelum admin meninjau daftar validasi di atas. Materi yang belum pasti harus diperbaiki atau dinonaktifkan, bukan ditebak.
