<?php
require 'pdo.php';
session_start();

if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true){
    header("Location: login.php");
    exit;
}

$current_username = $_SESSION['username'] ?? 'guest';
$user_id = $_SESSION['user_id'] ?? 1;

$page = 'dashboard';
$option = $_POST['option'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    switch ($option) {
        case 'expense_tab':
            $_SESSION['act'] = 'expense';
            $page = 'transaction';
            break;
        case 'income_tab':
            $_SESSION['act'] = 'income';
            $page = 'transaction';
            break;
        case 'confirm':
            $amount = (float)$_POST['amount'];
            $account_id = $_POST['account_id'];
            $category_id = $_POST['category_id'];
            $title = $_POST['title'];
            $date = $_POST['expense_date'];
            $details = $_POST['details'];
            
            $type = $_SESSION['act'];

            $pdo->beginTransaction();
            try {
                $sql = "INSERT INTO transactions (user_id, account_id, category_id, title, amount, transaction_date, details, type) 
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
                $pdo->prepare($sql)->execute([$user_id, $account_id, $category_id, $title, $amount, $date, $details, $type]);

                if ($type === 'expense') {
                    $updateSql = "UPDATE accounts SET balance = balance - ? WHERE account_id = ?";
                } else {
                    $updateSql = "UPDATE accounts SET balance = balance + ? WHERE account_id = ?";
                }
                $pdo->prepare($updateSql)->execute([$amount, $account_id]);

                $pdo->commit();
            } catch (Exception $e) {
                $pdo->rollBack();
                echo "Error saving: " . $e->getMessage();
            }
            
            header("Location: " . $_SERVER['PHP_SELF']);
            exit();
        case 'history':
            $_SESSION['act'] = 'history';
            $page = 'view_history';
            break;
        case 'edit':
            $page = 'edit_transaction';
            $transaction_id = $_POST['transaction_id'] ?? null;
            if ($transaction_id) {
                $transStmt = $pdo->prepare("SELECT * FROM transactions WHERE transaction_id = ? AND user_id = ?");
                $transStmt->execute([$transaction_id, $user_id]);
                $trans = $transStmt->fetch(PDO::FETCH_ASSOC);

                if($trans){
                    // Store the type in the session so the category fetcher below knows what to do
                    $_SESSION['edit_type'] = $trans['type']; 
                    $_SESSION['old_amount'] = $trans['amount'];
                    $_SESSION['old_account_id'] = $trans['account_id'];
                    $_SESSION['edit_transaction_id'] = $transaction_id;
                }
            }
            break;
        case 'save_edit':
            $trans_id = $_POST['transaction_id'];
            $new_amount = (float)$_POST['amount'];
            $new_account_id = $_POST['account_id'];
            $category_id = $_POST['category_id'];
            $title = $_POST['title'];
            $date = $_POST['expense_date'];
            $details = $_POST['details'];
            
            $old_amount = $_SESSION['old_amount'];
            $old_account_id = $_SESSION['old_account_id'];
            $type = $_SESSION['edit_type'];

            $pdo->beginTransaction();
            try {
                // A. Undo the old transaction's effect on the balance
                $undoOp = ($type === 'expense') ? "+" : "-";
                $pdo->prepare("UPDATE accounts SET balance = balance $undoOp ? WHERE account_id = ?")
                    ->execute([$old_amount, $old_account_id]);

                // B. Update the transaction record
                $updateSql = "UPDATE transactions SET account_id = ?, category_id = ?, title = ?, amount = ?, transaction_date = ?, details = ? 
                              WHERE transaction_id = ? AND user_id = ?";
                $pdo->prepare($updateSql)->execute([$new_account_id, $category_id, $title, $new_amount, $date, $details, $trans_id, $user_id]);

                // C. Apply the new transaction's effect on the balance
                $applyOp = ($type === 'expense') ? "-" : "+";
                $pdo->prepare("UPDATE accounts SET balance = balance $applyOp ? WHERE account_id = ?")
                    ->execute([$new_amount, $new_account_id]);

                $pdo->commit();
                unset($_SESSION['old_amount'], $_SESSION['old_account_id'], $_SESSION['edit_transaction_id'], $_SESSION['edit_type']);
            } catch (Exception $e) {
                $pdo->rollBack();
                echo "Update failed: " . $e->getMessage();
            }
            header("Location: " . $_SERVER['PHP_SELF']);
            exit();
        case 'delete':
            $trans_id = $_POST['transaction_id'];
            
            $stmt = $pdo->prepare("SELECT amount, account_id, type FROM transactions WHERE transaction_id = ? AND user_id = ?");
            $stmt->execute([$trans_id, $user_id]);
            $transData = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($transData) {
                $amount = $transData['amount'];
                $account_id = $transData['account_id'];
                $type = $transData['type'];

                $pdo->beginTransaction();
                try {
                    // 1. Delete the transaction
                    $pdo->prepare("DELETE FROM transactions WHERE transaction_id = ? AND user_id = ?")
                        ->execute([$trans_id, $user_id]);

                    // 2. Reverse its effect on the account balance
                    $balanceOp = ($type === 'expense') ? "+" : "-";
                    $pdo->prepare("UPDATE accounts SET balance = balance $balanceOp ? WHERE account_id = ?")
                        ->execute([$amount, $account_id]);

                    $pdo->commit();
                } catch (Exception $e) {
                    $pdo->rollBack();
                    echo "Delete failed: " . $e->getMessage();
                }
            }
            header("Location: " . $_SERVER['PHP_SELF']);
            exit();

        case 'back':
            $page = 'dashboard';
            break;
    }
}

$accStmt = $pdo->prepare('SELECT * FROM "accounts" WHERE user_id = ?');
$accStmt->execute([$user_id]);
$accounts = $accStmt->fetchAll(PDO::FETCH_ASSOC);
$total_balance = array_sum(array_column($accounts, 'balance'));

$current_act = $_SESSION['act'] ?? 'expense';

$cat_type = ($page === 'edit_transaction') ? ($_SESSION['edit_type'] ?? 'expense') : ($current_act);

if ($page === 'edit_transaction' && isset($trans['category_id'])) {
    // EDIT MODE: Get the unique names BUT make sure the specific ID we need is included
    $catStmt = $pdo->prepare("
        SELECT category_id, category_name FROM categories 
        WHERE user_id = ? AND type = ? AND category_id = ?
        UNION
        SELECT MIN(category_id), category_name FROM categories 
        WHERE user_id = ? AND type = ?
        GROUP BY category_name
    ");
    $catStmt->execute([$user_id, $cat_type, $trans['category_id'], $user_id, $cat_type]);
} else {
    // ADD MODE: Just show the clean, unique list
    $catStmt = $pdo->prepare("
        SELECT MIN(category_id) as category_id, category_name 
        FROM categories 
        WHERE user_id = ? AND type = ? 
        GROUP BY category_name 
        ORDER BY category_name ASC
    ");
    $catStmt->execute([$user_id, $cat_type]);
}
$categories = $catStmt->fetchAll(PDO::FETCH_ASSOC);

$transStmt = $pdo->prepare("
    SELECT t.*, c.category_name 
    FROM transactions t
    LEFT JOIN categories c ON t.category_id = c.category_id
    WHERE t.user_id = ? 
    ORDER BY t.transaction_date DESC
");
$transStmt->execute([$user_id]);
$transactions = $transStmt->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Expense Tracker</title>
</head>
<body>
    <?php include 'index.php'; ?>
    <?php if ($page === 'dashboard'): ?>
        <h2>Dashboard</h2>
        <h3>Total Balance: ₱ <?= number_format($total_balance, 2); ?></h3>
        <h4>My Accounts:</h4>
        
        <ul>
            <?php foreach ($accounts as $acc): ?>
                <li><?= htmlspecialchars($acc['account_name']) ?>: ₱ <?= number_format($acc['balance'], 2) ?></li>
            <?php endforeach; ?>
        </ul>

        <form method="POST">
            <button type="submit" name="option" value="expense_tab">Add Expense</button>
            <button type="submit" name="option" value="income_tab">Add Income</button>
            <button type="submit" name="option" value="history">History</button>
        </form>

    <?php elseif ($page === 'transaction'): ?>
        <h2>Track <?= ucfirst($_SESSION['act']); ?></h2>

        <form method="POST">
            <button type="submit" name="option" value="expense_tab" <?= $_SESSION['act'] === 'expense' ? 'disabled' : ''; ?>>Expense</button>
            <button type="submit" name="option" value="income_tab" <?= $_SESSION['act'] === 'income' ? 'disabled' : ''; ?>>Income</button>
        </form>

        <form method="POST">
            <input type="text" name="title" placeholder="<?= ucfirst($_SESSION['act']); ?> Title" required>
            <input type="number" step="0.01" name="amount" placeholder="₱ 0.00" required>
            <select name="account_id" required>
                <option value="" disabled selected>Select Account</option>
                <?php foreach ($accounts as $acc): ?>
                    <option value="<?= $acc['account_id'] ?>"><?= htmlspecialchars($acc['account_name']) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="category_id" required>
                <option value="" disabled selected>Select Category</option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= $cat['category_id'] ?>"><?= htmlspecialchars($cat['category_name']) ?></option>
                <?php endforeach; ?>
            </select>

            <input type="date" name="expense_date" value="<?= date('Y-m-d'); ?>" required>
            <input type="text" name="details" placeholder="Details...">

            <br><br>
            <button type="submit" name="option" value="confirm">Save <?= ucfirst($_SESSION['act']); ?></button>
            <button type="submit" name="option" value="back" formnovalidate>Cancel</button>
        </form>
    <?php elseif($page === 'view_history'): ?>
        <h1>Transaction History</h1>
        <form method="POST">
            <button type="submit" name="option" value="back" formnovalidate>Back</button>
        </form>
        <?php foreach($transactions as $trans): 
            $title = htmlspecialchars($trans['title']);
            $amount = htmlspecialchars($trans['amount']);
            $transaction_date = htmlspecialchars($trans['transaction_date']);
            $category = htmlspecialchars($trans['category_name']);
            $type = htmlspecialchars($trans['type']);
        ?>

        <div class="transaction" style="display: flex; gap: 10%;">
            <h3><?php echo $title?> </h3>
            <?php if($type==='expense'): ?>
                <p style="color:red;"> <?php echo "-₱". $amount ?></p>
            <?php else: ?>
                <p style="color:green;"><?php echo "₱" . $amount ?></p>
            <?php endif;?>
            <p><?php echo $transaction_date ?></p>
            <p><?php echo $category ?></p>
            <p><?php echo $type ?></p>
            <form method="POST">
                <input type="hidden" name="transaction_id" value="<?= $trans['transaction_id'] ?>">
                <button type="submit" name="option" value="edit">Edit</button>
                <button type="submit" name="option" value="delete">Delete</button>
            </form>
        </div>
        <hr>
        <?php endforeach; ?>
    <?php elseif($page === 'edit_transaction'): 
        $stmt = $pdo->prepare("SELECT * FROM transactions WHERE transaction_id = ?");
        $stmt->execute([$_SESSION['edit_transaction_id']]);
        $trans = $stmt->fetch(PDO::FETCH_ASSOC);
        
        ?>
        <h1>Edit Transaction</h1>
        <form action="" method="post">
            <input type="hidden" name="transaction_id" value="<?= $_SESSION['edit_transaction_id'] ?>">
            <input type="text" name="title" value="<?php echo htmlspecialchars($trans['title'])?>" required>
            <input type="number" step="0.01" name="amount" value="<?php echo htmlspecialchars($trans['amount'])?>" required>
            <select name="account_id" required>
                <?php foreach ($accounts as $acc): ?>
                    <option value="<?= $acc['account_id'] ?>" 
                        <?= ($acc['account_id'] == $trans['account_id']) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($acc['account_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <select name="category_id" required>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= $cat['category_id'] ?>" 
                        <?= ($cat['category_id'] == $trans['category_id']) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($cat['category_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <input type="date" name="expense_date" value="<?= $trans['transaction_date']; ?>" required>
            <input type="text" name="details" placeholder="Details...">
            <br><br>
            <button type="submit" name="option" value="save_edit">Save Changes</button>
            <button type="submit" name="option" value="history" formnovalidate>Cancel</button>
        </form>
        
    <?php endif; ?>

</body>
</html>