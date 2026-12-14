<?php
require_once 'db.php';

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $userId = isset($_GET['user_id']) ? intval($_GET['user_id']) : 1;
    $stmt = $pdo->prepare("SELECT id, direction, client_name, invoice_number, description, amount, currency_code, status, due_date FROM payment_requests WHERE user_id = ? ORDER BY id DESC");
    $stmt->execute([$userId]);
    $rows = $stmt->fetchAll();

    $meses = ['01'=>'ene.', '02'=>'feb.', '03'=>'mar.', '04'=>'abr.', '05'=>'may.', '06'=>'jun.', '07'=>'jul.', '08'=>'ago.', '09'=>'sep.', '10'=>'oct.', '11'=>'nov.', '12'=>'dic.'];
    $requests = array_map(function($r) use ($meses) {
        $ts = strtotime($r['due_date']);
        $dia = (int)date('d', $ts);
        $fechaFmt = $dia . ' de ' . $meses[date('m', $ts)] . ' de ' . date('Y', $ts);
        return [
            'id' => (int)$r['id'],
            'direction' => $r['direction'],
            'client_name' => $r['client_name'],
            'invoice_number' => $r['invoice_number'] ?? '',
            'description' => $r['description'] ?? '',
            'amount_display' => number_format((float)$r['amount'], 2, '.', ',') . ' ' . $r['currency_code'],
            'status' => $r['status'],
            'due_date' => $fechaFmt
        ];
    }, $rows);

    echo json_encode(['success' => true, 'requests' => $requests]);
    exit();
}

if ($method === 'POST') {
    $data = json_decode(file_get_contents("php://input"), true);
    $userId = intval($data['user_id'] ?? 1);
    $clientName = trim($data['client_name'] ?? '');
    $invoiceNumber = trim($data['invoice_number'] ?? '');
    $description = trim($data['description'] ?? '');
    $amount = floatval($data['amount'] ?? 0);
    $currency = trim($data['currency_code'] ?? 'USD');
    $dueDate = trim($data['due_date'] ?? date('Y-m-d', strtotime('+30 days')));

    if ($clientName === '' || $amount <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Cliente y monto son obligatorios']);
        exit();
    }

    $stmt = $pdo->prepare("INSERT INTO payment_requests (user_id, direction, client_name, invoice_number, description, amount, currency_code, status, due_date) VALUES (?, 'sent', ?, ?, ?, ?, ?, 'Pendiente', ?)");
    $stmt->execute([$userId, $clientName, $invoiceNumber, $description, $amount, $currency, $dueDate]);

    echo json_encode(['success' => true, 'message' => 'Solicitud de pago creada']);
    exit();
}