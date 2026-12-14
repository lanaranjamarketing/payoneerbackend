<?php
require_once 'db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Método no permitido']);
    exit();
}

$data = json_decode(file_get_contents("php://input"), true);
$action = $data['action'] ?? '';
$userId = intval($data['user_id'] ?? 1);

try {
    $pdo->beginTransaction();

    if ($action === 'convert') {
        $fromCurrency = strtoupper(trim($data['from_currency'] ?? 'USD'));
        $toCurrency   = strtoupper(trim($data['to_currency'] ?? 'EUR'));
        $fromAmount   = round(floatval($data['from_amount'] ?? 0), 2);
        $toAmount     = round(floatval($data['to_amount'] ?? 0), 2);
        $rate         = floatval($data['rate'] ?? 1);

        if ($fromAmount <= 0 || $fromCurrency === $toCurrency) {
            throw new Exception('Monto o divisas inválidas para la conversión');
        }

        // Verificar saldo disponible en divisa origen
        $stmt = $pdo->prepare("SELECT balance FROM wallets WHERE user_id = ? AND currency_code = ? FOR UPDATE");
        $stmt->execute([$userId, $fromCurrency]);
        $fromWallet = $stmt->fetch();

        if (!$fromWallet || floatval($fromWallet['balance']) < $fromAmount) {
            throw new Exception("Saldo insuficiente en $fromCurrency");
        }

        // Asegurar que exista la billetera destino
        $stmtTo = $pdo->prepare("SELECT balance FROM wallets WHERE user_id = ? AND currency_code = ? FOR UPDATE");
        $stmtTo->execute([$userId, $toCurrency]);
        if (!$stmtTo->fetch()) {
            $pdo->prepare("INSERT INTO wallets (user_id, currency_code, balance) VALUES (?, ?, 0.00)")
                ->execute([$userId, $toCurrency]);
        }

        // Actualizar ambos saldos
        $pdo->prepare("UPDATE wallets SET balance = balance - ? WHERE user_id = ? AND currency_code = ?")
            ->execute([$fromAmount, $userId, $fromCurrency]);
        $pdo->prepare("UPDATE wallets SET balance = balance + ? WHERE user_id = ? AND currency_code = ?")
            ->execute([$toAmount, $userId, $toCurrency]);

        // Registrar movimientos en el historial
        $hoy = date('Y-m-d');
        $pdo->prepare("INSERT INTO transactions (user_id, title, status, amount, currency_code, created_at) VALUES (?, ?, 'Completado', ?, ?, ?)")
            ->execute([$userId, "Conversión de divisa ($fromCurrency a $toCurrency)", -$fromAmount, $fromCurrency, $hoy]);
        $pdo->prepare("INSERT INTO transactions (user_id, title, status, amount, currency_code, created_at) VALUES (?, ?, 'Completado', ?, ?, ?)")
            ->execute([$userId, "Abono por conversión ($fromCurrency a $toCurrency • Tasa $rate)", $toAmount, $toCurrency, $hoy]);

        $pdo->commit();
        echo json_encode(['success' => true, 'message' => "Convertidos $fromAmount $fromCurrency a $toAmount $toCurrency"]);
        exit();
    }

    if ($action === 'withdraw') {
        $currency    = strtoupper(trim($data['currency_code'] ?? 'USD'));
        $amount      = round(floatval($data['amount'] ?? 0), 2);
        $bankName    = trim($data['bank_name'] ?? 'Cuenta Bancaria');
        $accountLast = trim($data['account_last'] ?? '0000');

        if ($amount <= 0) {
            throw new Exception('El monto a retirar debe ser mayor a 0');
        }

        $stmt = $pdo->prepare("SELECT balance FROM wallets WHERE user_id = ? AND currency_code = ? FOR UPDATE");
        $stmt->execute([$userId, $currency]);
        $wallet = $stmt->fetch();

        if (!$wallet || floatval($wallet['balance']) < $amount) {
            throw new Exception("Saldo insuficiente en $currency");
        }

        $pdo->prepare("UPDATE wallets SET balance = balance - ? WHERE user_id = ? AND currency_code = ?")
            ->execute([$amount, $userId, $currency]);

        $hoy = date('Y-m-d');
        $titulo = "Retiro a cuenta bancaria ($bankName •••• $accountLast)";
        $pdo->prepare("INSERT INTO transactions (user_id, title, status, amount, currency_code, created_at) VALUES (?, ?, 'Completado', ?, ?, ?)")
            ->execute([$userId, $titulo, -$amount, $currency, $hoy]);

        $pdo->commit();
        echo json_encode(['success' => true, 'message' => 'Transferencia al banco procesada']);
        exit();
    }

    if ($action === 'pay_balance' || $action === 'pay_other') {
        $currency       = strtoupper(trim($data['currency_code'] ?? 'USD'));
        $amount         = round(floatval($data['amount'] ?? 0), 2);
        $recipientEmail = trim($data['recipient_email'] ?? '');
        $concept        = trim($data['concept'] ?? 'Pago de servicios');
        $methodLabel    = trim($data['method_label'] ?? 'Balance Payoneer');

        if ($amount <= 0 || $recipientEmail === '') {
            throw new Exception('Completa el destinatario y un monto válido');
        }

        if ($action === 'pay_balance') {
            $stmt = $pdo->prepare("SELECT balance FROM wallets WHERE user_id = ? AND currency_code = ? FOR UPDATE");
            $stmt->execute([$userId, $currency]);
            $wallet = $stmt->fetch();

            if (!$wallet || floatval($wallet['balance']) < $amount) {
                throw new Exception("Saldo insuficiente en $currency");
            }

            $pdo->prepare("UPDATE wallets SET balance = balance - ? WHERE user_id = ? AND currency_code = ?")
                ->execute([$amount, $userId, $currency]);
        }

        $hoy = date('Y-m-d');
        $titulo = $action === 'pay_balance'
            ? "Pago enviado a $recipientEmail ($concept)"
            : "Pago con $methodLabel a $recipientEmail";

        $pdo->prepare("INSERT INTO transactions (user_id, title, status, amount, currency_code, created_at) VALUES (?, ?, 'Completado', ?, ?, ?)")
            ->execute([$userId, $titulo, -$amount, $currency, $hoy]);

        $pdo->commit();
        echo json_encode(['success' => true, 'message' => 'Pago realizado correctamente']);
        exit();
    }

    throw new Exception('Acción no reconocida');
} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}