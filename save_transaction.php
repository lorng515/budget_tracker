<?php
require_once 'db.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $userId = (int) ($_POST['user_id'] ?? 1);
    $categoryId = (int) ($_POST['category_id'] ?? 0);
    $amount = (float) ($_POST['amount'] ?? 0);
    $transactionDate = $_POST['transaction_date'] ?? date('Y-m-d');
    $description = trim($_POST['description'] ?? '');

    if ($categoryId > 0 && $amount > 0 && !empty($transactionDate)) {
        $stmt = $pdo->prepare("
            INSERT INTO Transactions (user_id, category_id, amount, transaction_date, description)
            VALUES (:user_id, :category_id, :amount, :transaction_date, :description)
        ");
        $stmt->execute([
            ':user_id' => $userId,
            ':category_id' => $categoryId,
            ':amount' => $amount,
            ':transaction_date' => $transactionDate,
            ':description' => $description
        ]);
    }
}

header('Location: index.php');
exit;
?>