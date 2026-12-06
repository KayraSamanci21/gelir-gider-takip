<?php
/**
 * Uygulama ayarları.
 * Bu dosya web üzerinden doğrudan açılamaz (app/.htaccess).
 */

$storage = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage';

return [
    // ---- Dosya konumları (hepsi web erişimine kapalı storage/ klasöründe) ----
    // Kullanıcı hesapları
    'users_file' => $storage . DIRECTORY_SEPARATOR . 'users.json',
    // Her kullanıcının kayıtları ayrı dosyada: storage/records/<kullanıcı-kimliği>.json
    'records_dir' => $storage . DIRECTORY_SEPARATOR . 'records',
    // Kategori bütçe limitleri, birikim hedefleri ve tekrarlayan giderler (kullanıcı başına bir dosya)
    'budgets_dir' => $storage . DIRECTORY_SEPARATOR . 'budgets',
    'goals_dir' => $storage . DIRECTORY_SEPARATOR . 'goals',
    'recurring_dir' => $storage . DIRECTORY_SEPARATOR . 'recurring',
    // Kullanıcının kendi eklediği kategoriler ve geri yükleme öncesi otomatik yedekler
    'categories_dir' => $storage . DIRECTORY_SEPARATOR . 'categories',
    'backups_dir' => $storage . DIRECTORY_SEPARATOR . 'backups',
    // Kullanıcı girişi eklenmeden önceki tek kayıt dosyası (ilk hesaba aktarılır)
    'legacy_records_file' => $storage . DIRECTORY_SEPARATOR . 'records.json',
    // PHP oturum dosyaları
    'sessions_dir' => $storage . DIRECTORY_SEPARATOR . 'sessions',
    // Hatalı giriş denemeleri
    'login_attempts_file' => $storage . DIRECTORY_SEPARATOR . 'login_attempts.json',

    'timezone' => 'Europe/Istanbul',

    // ---- Hesap ve oturum ----
    'password_min_length' => 8,
    // Bu kadar saniye işlem yapılmazsa oturum kapanır (2 saat)
    'session_idle_timeout' => 7200,
    // Aynı kullanıcı adı + IP için art arda bu kadar hatalı denemede giriş geçici olarak kilitlenir
    'login_max_attempts' => 5,
    'login_lock_seconds' => 900,

    // Tutar sınırları (kuruş cinsinden): 0,01 ₺ – 999.999.999,99 ₺
    'min_amount_cents' => 1,
    'max_amount_cents' => 99999999999,

    // Açıklama için en fazla karakter sayısı
    'description_max_length' => 200,

    // Kabul edilen tarih aralığı (yıl)
    'min_year' => 2000,
    'max_year' => 2100,

    // Türlere göre kategoriler (tek doğruluk kaynağı: arayüz de bunları kullanır)
    'categories' => [
        'income' => [
            'Maaş',
            'Burs',
            'Harçlık',
            'Ek iş / Serbest',
            'Hediye',
            'Yatırım getirisi',
            'Diğer gelir',
        ],
        'expense' => [
            'Kira',
            'Market',
            'Yemek',
            'Ulaşım',
            'Faturalar',
            'Eğitim',
            'Sağlık',
            'Giyim',
            'Eğlence',
            'Abonelikler',
            'Diğer gider',
        ],
    ],
];
