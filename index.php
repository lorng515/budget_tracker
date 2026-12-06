<?php
session_start();
require_once 'db.php';

if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$selectedMonth = $_GET['month'] ?? '2026-12';
$userId = (int) $_SESSION['user_id'];
$userName = $_SESSION['user_name'] ?? 'User';

// 1. ទាញបញ្ជីប្រភេទ (Categories)
$categories = $pdo->query("SELECT category_id, name, type FROM Categories ORDER BY type, name")->fetchAll(PDO::FETCH_ASSOC);

// 2. ទាញផ្ទាំងសង្ខេបហិរញ្ញវត្ថុ (Financial Summary) របស់អ្នកប្រើប្រាស់
$summaryStmt = $pdo->prepare("
    SELECT
        COALESCE(SUM(CASE WHEN c.type = 'Income' THEN t.amount ELSE 0 END), 0) AS total_income,
        COALESCE(SUM(CASE WHEN c.type = 'Expense' THEN t.amount ELSE 0 END), 0) AS total_expense
    FROM Transactions t
    JOIN Categories c ON t.category_id = c.category_id
    WHERE t.user_id = :user_id
");
$summaryStmt->execute([':user_id' => $userId]);
$summary = $summaryStmt->fetch(PDO::FETCH_ASSOC);
$netBalance = (float) $summary['total_income'] - (float) $summary['total_expense'];

// 3. ទាញ Budget vs. Actual សម្រាប់ខែដែលបានជ្រើសរើស
$budgetStmt = $pdo->prepare("
    SELECT
        c.name AS category_name,
        b.month,
        b.limit_amount AS budget_limit,
        COALESCE(SUM(t.amount), 0) AS actual_spent,
        (b.limit_amount - COALESCE(SUM(t.amount), 0)) AS remaining_budget
    FROM Budgets b
    JOIN Categories c ON b.category_id = c.category_id
    LEFT JOIN Transactions t
        ON b.user_id = t.user_id
        AND b.category_id = t.category_id
        AND DATE_FORMAT(t.transaction_date, '%Y-%m') = b.month
    WHERE b.user_id = :user_id AND b.month = :month
    GROUP BY b.budget_id, c.name, b.month, b.limit_amount
    ORDER BY c.name
");
$budgetStmt->execute([
    ':user_id' => $userId,
    ':month' => $selectedMonth
]);
$budgets = $budgetStmt->fetchAll(PDO::FETCH_ASSOC);

// 4. ទាញប្រវត្តិប្រតិបត្តិការ (Transactions) របស់អ្នកប្រើប្រាស់
$transStmt = $pdo->prepare("
    SELECT
        t.transaction_id,
        t.transaction_date,
        c.name AS category_name,
        c.type AS category_type,
        t.description,
        t.amount
    FROM Transactions t
    JOIN Categories c ON t.category_id = c.category_id
    WHERE t.user_id = :user_id
    ORDER BY t.transaction_date DESC, t.transaction_id DESC
");
$transStmt->execute([':user_id' => $userId]);
$transactions = $transStmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Budget Tracking System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light py-4">
<div class="container" style="max-width: 900px;">
    <div class="card border-0 shadow-sm rounded-4 mb-4">
        <div class="card-body p-4">
            <!-- Header -->
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
                <div>
                    <h4 class="fw-bold mb-1">Budget Tracking System</h4>
                    <div class="text-muted small">User: <?= htmlspecialchars($userName) ?> | Live MySQL Database</div>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <form method="GET" class="d-flex align-items-center gap-2">
                        <label for="month" class="form-label mb-0 small fw-semibold">Month:</label>
                        <input type="text" id="month" name="month" class="form-control form-control-sm"
                               style="width: 110px;" value="<?= htmlspecialchars($selectedMonth) ?>" placeholder="YYYY-MM">
                        <button type="submit" class="btn btn-sm btn-primary">Filter</button>
                    </form>
                    <a href="logout.php" class="btn btn-sm btn-outline-secondary">Logout</a>
                </div>
            </div>

            <!-- Financial Summary -->
            <div class="row g-3 mb-4">
                <div class="col-md-4">
                    <div class="p-3 rounded-3 bg-success-subtle border border-success-subtle">
                        <div class="small text-success-emphasis fw-semibold">Total Income</div>
                        <div class="fs-5 fw-bold text-success">$<?= number_format((float) $summary['total_income'], 2) ?></div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="p-3 rounded-3 bg-danger-subtle border border-danger-subtle">
                        <div class="small text-danger-emphasis fw-semibold">Total Expense</div>
                        <div class="fs-5 fw-bold text-danger">$<?= number_format((float) $summary['total_expense'], 2) ?></div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="p-3 rounded-3 bg-primary-subtle border border-primary-subtle">
                        <div class="small text-primary-emphasis fw-semibold">Net Balance</div>
                        <div class="fs-5 fw-bold text-primary">$<?= number_format($netBalance, 2) ?></div>
                    </div>
                </div>
            </div>

            <!-- Budget vs Actual Table -->
            <h6 class="fw-bold mb-2">Budget vs. Actual (<?= htmlspecialchars($selectedMonth) ?>)</h6>
            <div class="table-responsive mb-4">
                <table class="table table-bordered table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Category</th>
                            <th class="text-end">Budget Limit</th>
                            <th class="text-end">Actual Spent</th>
                            <th class="text-end">Remaining</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($budgets)): ?>
                            <tr>
                                <td colspan="5" class="text-center text-muted py-3">No budget set for this month.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($budgets as $b): ?>
                                <?php
                                    $limit = (float) $b['budget_limit'];
                                    $spent = (float) $b['actual_spent'];
                                    $rem = (float) $b['remaining_budget'];
                                    if ($spent > $limit) {
                                        $badge = '<span class="badge text-bg-danger">OVERSPENT</span>';
                                    } elseif ($spent == $limit) {
                                        $badge = '<span class="badge text-bg-warning">AT LIMIT</span>';
                                    } else {
                                        $badge = '<span class="badge text-bg-success">WITHIN BUDGET</span>';
                                    }
                                ?>
                                <tr>
                                    <td class="fw-semibold"><?= htmlspecialchars($b['category_name']) ?></td>
                                    <td class="text-end">$<?= number_format($limit, 2) ?></td>
                                    <td class="text-end">$<?= number_format($spent, 2) ?></td>
                                    <td class="text-end <?= $rem < 0 ? 'text-danger fw-bold' : '' ?>">
                                        $<?= number_format($rem, 2) ?>
                                    </td>
                                    <td><?= $badge ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- Add Transaction Form -->
            <h6 class="fw-bold mb-2">Add New Transaction</h6>
            <form action="save_transaction.php" method="POST" class="row g-2 mb-4">
                <div class="col-md-3">
                    <select name="category_id" class="form-select form-select-sm" required>
                        <option value="">Select Category</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= (int) $cat['category_id'] ?>">
                                <?= htmlspecialchars($cat['name']) ?> (<?= htmlspecialchars($cat['type']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <input type="number" step="0.01" min="0.01" name="amount" class="form-control form-control-sm"
                           placeholder="Amount" required>
                </div>
                <div class="col-md-3">
                    <input type="date" name="transaction_date" class="form-control form-control-sm"
                           value="<?= date('Y-m-d') ?>" required>
                </div>
                <div class="col-md-2">
                    <input type="text" name="description" class="form-control form-control-sm" placeholder="Note">
                </div>
                <div class="col-md-2 d-grid">
                    <button type="submit" class="btn btn-sm btn-success">Save</button>
                </div>
            </form>

            <!-- Transactions History -->
            <h6 class="fw-bold mb-2">Recent Transactions</h6>
            <div class="table-responsive">
                <table class="table table-striped table-sm align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Date</th>
                            <th>Category</th>
                            <th>Type</th>
                            <th>Description</th>
                            <th class="text-end">Amount</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($transactions)): ?>
                            <tr>
                                <td colspan="5" class="text-center text-muted py-3">No transactions found.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($transactions as $t): ?>
                                <tr>
                                    <td><?= htmlspecialchars($t['transaction_date']) ?></td>
                                    <td><?= htmlspecialchars($t['category_name']) ?></td>
                                    <td>
                                        <span class="badge <?= $t['category_type'] === 'Income' ? 'text-bg-success' : 'text-bg-danger' ?>">
                                            <?= htmlspecialchars($t['category_type']) ?>
                                        </span>
                                    </td>
                                    <td><?= htmlspecialchars($t['description']) ?></td>
                                    <td class="text-end fw-semibold <?= $t['category_type'] === 'Income' ? 'text-success' : 'text-danger' ?>">
                                        <?= $t['category_type'] === 'Income' ? '+' : '-' ?>$<?= number_format((float) $t['amount'], 2) ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
</body>
</html>