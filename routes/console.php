<?php

use App\Console\Commands\CheckProductionReadiness;
use App\Jobs\RecordQueueHeartbeat;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Enkripsi ulang yang tertahan lebih dari 10 menit dijadwalkan ulang (US-12).
Schedule::command('berkas:periksa-enkripsi')->everyFiveMinutes()->withoutOverlapping();

// Salinan slot Diterima ke 04 Bukti Unit yang tertahan lebih dari 60 menit dijadwalkan ulang (US-17).
Schedule::command('permintaan:periksa-salinan')->everyFifteenMinutes()->withoutOverlapping();

// Pengingat tenggat H-3 (3 hari kerja) dan hari-H ke PIC unit, setiap pagi waktu yayasan (US-18).
Schedule::command('permintaan:kirim-pengingat')->dailyAt('07:00')->timezone(config('app.business_timezone'))->withoutOverlapping();

// Slot yang belum Diterima setelah 10 hari kerja sesudah tenggat diteruskan ke Dewan Pengawas (US-18, F-21).
// Perintahnya sendiri juga berhenti di hari libur nasional dan cuti bersama.
Schedule::command('permintaan:eskalasi')->weekdays()->dailyAt('07:00')->timezone(config('app.business_timezone'))->withoutOverlapping();

// Share yang lewat tanggal kedaluwarsanya ditandai Kedaluwarsa dan dicatat (US-19); aksesnya sudah berhenti saat
// tanggalnya lewat karena dicek di setiap permintaan.
Schedule::command('berbagi:akhiri-kedaluwarsa')->dailyAt('00:05')->timezone(config('app.business_timezone'))->withoutOverlapping();

// Pengajuan H-09 yang tidak diputuskan dalam 7 hari dibatalkan dan pengajunya diberi tahu (US-22).
Schedule::command('persetujuan:batalkan-kedaluwarsa')->hourly()->withoutOverlapping();

// Salinan log audit hari sebelumnya ke luar server dan hash ujung rantai ke Dewan Pengawas di luar domain (US-25, F-20).
Schedule::command('log:salin-harian')->dailyAt('00:15')->timezone(config('app.business_timezone'))->withoutOverlapping();

// Pengingat tinjauan log admin Google Workspace tiap 3 bulan ke Dewan Pengawas (US-27, r2 6.8 butir 5).
Schedule::command('log:ingatkan-tinjauan-google')->cron('0 8 1 1,4,7,10 *')->timezone(config('app.business_timezone'));

// Tindak lanjut yang belum selesai sesudah tenggat Piagam diteruskan ke Dewan Pengawas (F-21, Langkah 5a).
Schedule::command('tindak-lanjut:eskalasi')->weekdays()->dailyAt('07:00')->timezone(config('app.business_timezone'))->withoutOverlapping();

// Cadangan harian basis data dan berkas ke Shared Drive cadangan lewat restic, retensi P4 (NF-04, Langkah 6b).
// Berjalan di latar agar tugas lain di menit yang sama tidak menunggu restic selesai.
Schedule::command('cadangan:jalankan')->dailyAt('01:30')->timezone(config('app.business_timezone'))->withoutOverlapping()->runInBackground();

// Uji pulihkan cadangan tiap 3 bulan, di luar jam cadangan; hasilnya dikirim ke Dewan Pengawas dan Super Admin (Langkah 6b).
Schedule::command('cadangan:uji-pulihkan')->cron('0 3 1 1,4,7,10 *')->timezone(config('app.business_timezone'))->withoutOverlapping()->runInBackground();

// Detak scheduler dan queue worker untuk sistem:cek-produksi (Langkah 6a).
Schedule::call(function (): void {
    Cache::forever(CheckProductionReadiness::SchedulerHeartbeatKey, now()->timestamp);
    RecordQueueHeartbeat::dispatch();
})->everyMinute()->name('detak-scheduler');
