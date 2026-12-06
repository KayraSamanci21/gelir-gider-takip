<?php
/**
 * Kayıt API'si – yalnızca giriş yapmış kullanıcının kendi kayıtları üzerinde çalışır.
 * Oturum yoksa 401 döner.
 *
 * GET  api/records.php?month=YYYY-MM&type=all|income|expense&category=...
 *      -> Seçilen ayın özeti, filtrelenmiş kayıtlar ve bütçe uyarıları.
 *         Önce ödeme günü gelen tekrarlayan giderler kayda eklenir (her ödeme yalnızca bir kez).
 *
 * POST api/records.php   (Content-Type: application/json, X-Requested-With: fetch, X-CSRF-Token: <anahtar>)
 *      {"action":"create", "type", "amount", "category", "date", "description"}
 *      {"action":"update", "id", "type", "amount", "category", "date", "description"}
 *      {"action":"delete", "id"}
 */

require dirname(__DIR__) . '/app/api.php';

api_handle($config, function (array $user, string $method, array $body, string $action) use ($config) {
    // Kayıt dosyası istemciden gelen bir değerle değil, oturumdaki kullanıcıdan belirlenir.
    $service = app_record_service($config, $user);

    if ($method === 'GET') {
        $month = api_month_param($config);
        $type = isset($_GET['type']) && is_string($_GET['type']) ? $_GET['type'] : 'all';
        $category = isset($_GET['category']) && is_string($_GET['category']) ? trim($_GET['category']) : '';

        if (!in_array($type, ['all', 'income', 'expense'], true)) {
            json_error(422, 'Bilinmeyen kayıt türü filtresi.', ['type' => 'Geçersiz tür.']);
        }
        if ($category !== '' && !$service->isKnownCategory($category, $type)) {
            json_error(422, 'Seçilen kategori bu tür için geçerli değil.', ['category' => 'Geçersiz kategori.']);
        }

        // Arama ve gelişmiş filtreler (isteğe bağlı)
        $search = [];
        $errors = [];
        $q = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';
        if ($q !== '') {
            if (!Validate::isValidUtf8($q) || Validate::textLength($q) > 100) {
                $errors['q'] = 'Arama metni en fazla 100 karakter olabilir.';
            } else {
                $search['q'] = $q;
            }
        }
        foreach (['min' => 'En düşük tutar', 'max' => 'En yüksek tutar'] as $key => $label) {
            $raw = isset($_GET[$key]) && is_string($_GET[$key]) ? trim($_GET[$key]) : '';
            if ($raw === '') {
                continue;
            }
            try {
                $search[$key . '_cents'] = Validate::parseAmountToCents($raw);
            } catch (InvalidArgumentException $e) {
                $errors[$key] = $label . ': ' . $e->getMessage();
            }
        }
        if (isset($search['min_cents'], $search['max_cents']) && $search['min_cents'] > $search['max_cents']) {
            $errors['max'] = 'En yüksek tutar, en düşük tutardan küçük olamaz.';
        }
        foreach (['from', 'to'] as $key) {
            $raw = isset($_GET[$key]) && is_string($_GET[$key]) ? trim($_GET[$key]) : '';
            if ($raw === '') {
                continue;
            }
            $date = Validate::date($raw, $key, $errors, $config);
            if ($date !== null) {
                $search[$key] = $date;
            }
        }
        if (isset($search['from'], $search['to']) && $search['from'] > $search['to']) {
            $errors['to'] = 'Bitiş tarihi başlangıç tarihinden önce olamaz.';
        }
        if ($errors) {
            json_error(422, 'Arama filtrelerini kontrol edin.', $errors);
        }

        $warnings = [];

        // Ödeme günü gelen tekrarlayan giderleri kayda ekle
        $generated = 0;
        $upcoming = [];
        try {
            $recurring = app_recurring_service($config, $user);
            $generated = $recurring->processDue();
            // Önümüzdeki 7 gün içinde ödeme günü gelecek tekrarlayan gelir/giderler
            $upcoming = $recurring->upcoming(7);
        } catch (StorageException $e) {
            $warnings[] = 'Tekrarlayan giderler işlenemedi: ' . $e->getMessage();
        }

        $result = $service->listMonth($month, $type, $category, $search);

        // Bu ayın bütçe uyarıları (%80 ve üzeri)
        $alerts = [];
        try {
            $alerts = app_budget_service($config, $user)->alertsForMonth($month, app_record_store($config, $user)->all());
        } catch (StorageException $e) {
            $warnings[] = 'Bütçe limitleri okunamadı: ' . $e->getMessage();
        }

        json_response(200, ['ok' => true] + $result + [
            'budget_alerts' => $alerts,
            'recurring_generated' => $generated,
            'upcoming' => $upcoming,
            'warnings' => $warnings,
        ]);
    }

    switch ($action) {
        case 'create':
            $record = $service->create($body);
            json_response(201, ['ok' => true, 'message' => 'Kayıt başarıyla eklendi.', 'record' => $record]);
            break;

        case 'update':
            $record = $service->update($body['id'] ?? null, $body);
            json_response(200, ['ok' => true, 'message' => 'Kayıt güncellendi.', 'record' => $record]);
            break;

        case 'delete':
            $service->delete($body['id'] ?? null);
            json_response(200, ['ok' => true, 'message' => 'Kayıt silindi.']);
            break;
    }
});
