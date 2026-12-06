<?php
/**
 * Birikim hedefleri API'si (yalnızca oturumdaki kullanıcının hedefleri).
 * Katkılar gelir-gider kayıtlarına eklenmez.
 *
 * GET  api/goals.php
 *      -> Hedefler (biriken, kalan, yüzde, tamamlandı / süresi geçti bilgisi, katkı geçmişi)
 *
 * POST api/goals.php
 *      {"action":"create", "name", "target", "target_date", "initial"}
 *      {"action":"update", "id", "name", "target", "target_date", "initial"}
 *      {"action":"delete", "id"}
 *      {"action":"contribute", "id", "amount", "date", "note"}
 *      {"action":"delete_contribution", "id", "contribution_id"}
 */

require dirname(__DIR__) . '/app/api.php';

api_handle($config, function (array $user, string $method, array $body, string $action) use ($config) {
    $service = app_goal_service($config, $user);

    if ($method === 'GET') {
        json_response(200, ['ok' => true] + $service->listAll() + ['capacity' => goals_saving_capacity($config, $user, $service)]);
    }

    switch ($action) {
        case 'create':
            $goal = $service->create($body);
            json_response(201, ['ok' => true, 'message' => '"' . $goal['name'] . '" hedefi oluşturuldu.', 'goal' => $goal]);
            break;

        case 'update':
            $goal = $service->update($body['id'] ?? null, $body);
            json_response(200, ['ok' => true, 'message' => 'Hedef güncellendi.', 'goal' => $goal]);
            break;

        case 'delete':
            $service->delete($body['id'] ?? null);
            json_response(200, ['ok' => true, 'message' => 'Hedef silindi.']);
            break;

        case 'contribute':
            $goal = $service->contribute($body['id'] ?? null, $body);
            $message = $goal['completed']
                ? 'Katkı eklendi. Tebrikler, "' . $goal['name'] . '" hedefine ulaştın!'
                : 'Katkı eklendi.';
            json_response(200, ['ok' => true, 'message' => $message, 'goal' => $goal]);
            break;

        case 'delete_contribution':
            $goal = $service->deleteContribution($body['id'] ?? null, $body['contribution_id'] ?? null);
            json_response(200, ['ok' => true, 'message' => 'Katkı silindi.', 'goal' => $goal]);
            break;
    }
});

/**
 * Bu ay hedeflere ne kadar ayrılabileceğine dair öneri:
 * bu ayın geliri − gideri + ay sonuna kadar gelecek tekrarlayan gelirler
 * − ay sonuna kadar ödenecek tekrarlayan giderler − bu ay zaten yapılan katkılar.
 *
 * @param array<string, mixed> $config
 * @param array<string, mixed> $user
 * @return array<string, mixed>
 */
function goals_saving_capacity(array $config, array $user, GoalService $goals): array
{
    $today = Validate::today();
    $month = substr($today, 0, 7);
    $recurring = app_recurring_service($config, $user);
    $recurring->processDue();

    $income = 0;
    $expense = 0;
    foreach (app_record_store($config, $user)->all() as $r) {
        if (strncmp($r['date'], $month, 7) === 0) {
            if ($r['type'] === 'income') {
                $income += $r['amount_cents'];
            } else {
                $expense += $r['amount_cents'];
            }
        }
    }
    $rest = $recurring->remainingThisMonth($today);
    $contributed = $goals->contributedInMonth($month);
    $available = $income - $expense + $rest['income_cents'] - $rest['expense_cents'] - $contributed;

    return [
        'month' => $month,
        'income_cents' => $income,
        'expense_cents' => $expense,
        'upcoming_income_cents' => $rest['income_cents'],
        'upcoming_expense_cents' => $rest['expense_cents'],
        'contributed_cents' => $contributed,
        'available_cents' => $available,
    ];
}