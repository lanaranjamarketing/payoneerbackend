<?php
require_once 'db.php';

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $userId = isset($_GET['user_id']) ? intval($_GET['user_id']) : 1;
    $stmt = $pdo->prepare("SELECT id, title, amount, currency_code, status, due_date, link_url FROM payment_links WHERE user_id = ? ORDER BY id DESC");
    $stmt->execute([$userId]);
    $rows = $stmt->fetchAll();

    $meses = ['01'=>'ene.', '02'=>'feb.', '03'=>'mar.', '04'=>'abr.', '05'=>'may.', '06'=>'jun.', '07'=>'jul.', '08'=>'ago.', '09'=>'sep.', '10'=>'oct.', '11'=>'nov.', '12'=>'dic.'];
    $links = array_map(function($r) use ($meses) {
        $ts = strtotime($r['due_date']);
        $fechaFmt = date('d', $ts) . ' ' . $meses[date('m', $ts)] . ' ' . date('Y', $ts);
        return [
            'id' => (int)$r['id'],
            'title' => $r['title'],
            'amount_display' => $r['amount'] === null ? 'Abierto - ' . $r['currency_code'] : number_format((float)$r['amount'], 2, '.', ',') . ' ' . $r['currency_code'],
            'status' => $r['status'],
            'due_date' => $fechaFmt,
            'link_url' => $r['link_url']
        ];
    }, $rows);

    echo json_encode(['success' => true, 'links' => $links]);
    exit();
}

if ($method === 'POST') {
    $data = json_decode(file_get_contents("php://input"), true);
    $userId = intval($data['user_id'] ?? 1);
    $title = trim($data['title'] ?? '');
    $isOpenAmount = !empty($data['is_open_amount']);
    $amount = $isOpenAmount ? null : floatval($data['amount'] ?? 0);
    $currency = trim($data['currency_code'] ?? 'USD');
    $dueDate = trim($data['due_date'] ?? date('Y-m-d', strtotime('+15 days')));

    if ($title === '') {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'El concepto es obligatorio']);
        exit();
    }

    $slug = strtolower(preg_replace('/[^A-Za-z0-9-]+/', '-', $title)) . '-' . rand(100, 999);
    $linkUrl = "https://pay.payoneer.com/lnk/" . $slug;

    $stmt = $pdo->prepare("INSERT INTO payment_links (user_id, title, amount, currency_code, status, due_date, link_url) VALUES (?, ?, ?, ?, 'Activo', ?, ?)");
    $stmt->execute([$userId, $title, $amount, $currency, $dueDate, $linkUrl]);

    echo json_encode(['success' => true, 'message' => 'Link de pago generado', 'link_url' => $linkUrl]);
    exit();
}