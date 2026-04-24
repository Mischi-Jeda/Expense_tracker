<?php
require 'pdo.php';
session_start();

if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true){
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$page = 'dashboard';
$error = '';

function updateBalance($pdo, $accountId, $amount, $type, $isUndo = false) {
    $isExpense = ($type === 'expense');
    $operator = $isUndo ? ($isExpense ? '+' : '-') : ($isExpense ? '-' : '+');
    
    $sql = "UPDATE accounts SET balance = balance $operator ? WHERE account_id = ?";
    $pdo->prepare($sql)->execute([$amount, $accountId]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $option = $_POST['option'] ?? '';

    switch ($option) {
        case 'expense_tab':
        case 'income_tab':
            $_SESSION['act'] = ($option === 'expense_tab') ? 'expense' : 'income';
            $page = 'transaction';
            break;

        case 'confirm':
            try {
                $pdo->beginTransaction();
                $type = $_SESSION['act'];
                
                $sql = "INSERT INTO transactions (user_id, account_id, category_id, title, amount, transaction_date, details, type) 
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
                $pdo->prepare($sql)->execute([
                    $user_id, $_POST['account_id'], $_POST['category_id'], 
                    $_POST['title'], (float)$_POST['amount'], $_POST['expense_date'], 
                    $_POST['details'], $type
                ]);

                updateBalance($pdo, $_POST['account_id'], $_POST['amount'], $type);
                
                $pdo->commit();
                header("Location: " . $_SERVER['PHP_SELF']);
                exit();
            } catch (Exception $e) {
                $pdo->rollBack();
                $error = "Transaction failed: " . $e->getMessage();
            }
            break;

        case 'save_edit':
            try {
                $pdo->beginTransaction();

                updateBalance($pdo, $_SESSION['old_account_id'], $_SESSION['old_amount'], $_SESSION['edit_type'], true);

                $sql = "UPDATE transactions SET account_id = ?, category_id = ?, title = ?, amount = ?, transaction_date = ?, details = ? 
                        WHERE transaction_id = ? AND user_id = ?";
                $pdo->prepare($sql)->execute([
                    $_POST['account_id'], $_POST['category_id'], $_POST['title'], 
                    (float)$_POST['amount'], $_POST['expense_date'], $_POST['details'], 
                    $_POST['transaction_id'], $user_id
                ]);

                updateBalance($pdo, $_POST['account_id'], $_POST['amount'], $_SESSION['edit_type']);

                $pdo->commit();
                unset($_SESSION['old_amount'], $_SESSION['old_account_id'], $_SESSION['edit_transaction_id'], $_SESSION['edit_type']);
                header("Location: " . $_SERVER['PHP_SELF']);
                exit();
            } catch (Exception $e) {
                $pdo->rollBack();
                $error = "Update failed.";
            }
            break;

        case 'delete':
            try {
                $stmt = $pdo->prepare("SELECT amount, account_id, type FROM transactions WHERE transaction_id = ? AND user_id = ?");
                $stmt->execute([$_POST['transaction_id'], $user_id]);
                $trans = $stmt->fetch();

                if ($trans) {
                    $pdo->beginTransaction();
                    $pdo->prepare("DELETE FROM transactions WHERE transaction_id = ?")->execute([$_POST['transaction_id']]);
                    updateBalance($pdo, $trans['account_id'], $trans['amount'], $trans['type'], true);
                    $pdo->commit();
                }
                header("Location: " . $_SERVER['PHP_SELF']);
                exit();
            } catch (Exception $e) {
                if($pdo->inTransaction()) $pdo->rollBack();
                $error = "Delete failed.";
            }
            break;

        case 'edit':
            $page = 'edit_transaction';
            $stmt = $pdo->prepare("SELECT * FROM transactions WHERE transaction_id = ? AND user_id = ?");
            $stmt->execute([$_POST['transaction_id'], $user_id]);
            $editData = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($editData) {
                $_SESSION['edit_type'] = $editData['type'];
                $_SESSION['old_amount'] = $editData['amount'];
                $_SESSION['old_account_id'] = $editData['account_id'];
                $_SESSION['edit_transaction_id'] = $_POST['transaction_id'];
            }
            break;

        case 'history': $page = 'view_history'; break;
        case 'back': $page = 'dashboard'; break;
    }
}

$accounts = $pdo->prepare('SELECT * FROM accounts WHERE user_id = ?');
$accounts->execute([$user_id]);
$accountList = $accounts->fetchAll(PDO::FETCH_ASSOC);
$total_balance = array_sum(array_column($accountList, 'balance'));

$current_act = $_SESSION['act'] ?? 'expense';
$cat_type = ($page === 'edit_transaction') ? ($_SESSION['edit_type'] ?? 'expense') : $current_act;

$catStmt = $pdo->prepare("SELECT MIN(category_id) as category_id, category_name FROM categories WHERE user_id = ? AND type = ? GROUP BY category_name ORDER BY category_name ASC");
$catStmt->execute([$user_id, $cat_type]);
$categories = $catStmt->fetchAll(PDO::FETCH_ASSOC);

$transStmt = $pdo->prepare("SELECT t.*, c.category_name FROM transactions t LEFT JOIN categories c ON t.category_id = c.category_id WHERE t.user_id = ? ORDER BY t.transaction_date DESC");
$transStmt->execute([$user_id]);
$transactions = $transStmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Expense Tracker</title>
    <style>
        .error { color: red; border: 1px solid red; padding: 10px; margin: 10px 0; }
        .transaction-row { display: flex; gap: 20px; align-items: center; border-bottom: 1px solid #ccc; padding: 10px 0; }
        .neg { color: red; } .pos { color: green; }
    </style>
</head>
<body>
    <main>
        <?php include 'index.php'?>

        <?php if ($error): ?>
            <div class="error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <?php if ($page === 'dashboard'): ?>
            <h2>Dashboard</h2>
            <div class="balance-card">
        <h2>Total Balance</h2>
        <h3>₱ <?= number_format($total_balance, 2); ?></h3>
        
        <h4>My Accounts</h4>
            <ul>
                <?php foreach ($accountList as $acc): ?>
                    <li>
                        <span><?= htmlspecialchars($acc['account_name']) ?></span>
                        <strong>₱ <?= number_format($acc['balance'], 2) ?></strong>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
            <form method="POST">
                <button type="submit" name="option" value="expense_tab">Add Expense</button>
                <button type="submit" name="option" value="income_tab">Add Income</button>
                <button type="submit" name="option" value="history">History</button>
            </form>

        <?php elseif ($page === 'transaction' || $page === 'edit_transaction'): ?>
            <?php 
                $isEdit = ($page === 'edit_transaction');
                $displayTitle = $isEdit ? "Edit Transaction" : "Track " . ucfirst($_SESSION['act']);
                $btnValue = $isEdit ? "save_edit" : "confirm";
                
                $val = $isEdit ? $editData : ['title'=>'','amount'=>'','account_id'=>'','category_id'=>'','transaction_date'=>date('Y-m-d'),'details'=>''];
            ?>
            <h2><?= $displayTitle ?></h2>
            <form method="POST">
                <input type="hidden" name="transaction_id" value="<?= $_SESSION['edit_transaction_id'] ?? '' ?>">
                <input type="text" name="title" value="<?= htmlspecialchars($val['title']) ?>" placeholder="Title" required>
                <input type="number" step="0.01" name="amount" value="<?= htmlspecialchars($val['amount']) ?>" placeholder="₱ 0.00" required>
                
                <select name="account_id" required>
                    <?php foreach ($accountList as $acc): ?>
                        <option value="<?= $acc['account_id'] ?>" <?= $acc['account_id'] == $val['account_id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($acc['account_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <select name="category_id" required>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= $cat['category_id'] ?>" <?= $cat['category_id'] == $val['category_id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($cat['category_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <input type="date" name="expense_date" value="<?= $val['transaction_date'] ?>" required>
                <input type="text" name="details" value="<?= htmlspecialchars($val['details']) ?>" placeholder="Details...">
                
                <button type="submit" name="option" value="<?= $btnValue ?>">Save</button>
                <button type="submit" name="option" value="back" formnovalidate>Cancel</button>
            </form>

        <?php elseif ($page === 'view_history'): ?>
            <h1>History</h1>
            <form method="POST"><button type="submit" name="option" value="back">Back</button></form>
            <?php foreach($transactions as $trans): ?>
                <div class="transaction-item">
                    <div class="transaction-data">
                        <span class="transaction-date"><?= htmlspecialchars($trans['transaction_date']) ?></span>
                        
                        <span class="transaction-title"><?= htmlspecialchars($trans['title']) ?></span>
                        
                        <span class="<?= $trans['type'] === 'expense' ? 'neg' : 'pos' ?>">
                            <?= ($trans['type'] === 'expense' ? '- ' : '+ ') ?> ₱ <?= number_format($trans['amount'], 2) ?>
                        </span>
                        
                        <span class="transaction-category">(<?= htmlspecialchars($trans['category_name']) ?>)</span>
                    </div>

                    <div class="action-group">
                        <form method="POST" style="margin: 0;">
                            <input type="hidden" name="transaction_id" value="<?= $trans['transaction_id'] ?>">
                            <button type="submit" name="option" value="edit" class="btn-secondary">Edit</button>
                            <button type="submit" name="option" value="delete" class="btn-danger" onclick="return confirm('Delete this transaction?')">Delete</button>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </main>

</body>
</html>