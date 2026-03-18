<?php 
require 'pdo.php';
session_start();
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true){
    header("Location: login.php");
    exit;
}

$page = 'acc_overview';

$user_id = $_SESSION['user_id'] ?? 1;
$accStmt = $pdo->prepare('SELECT * FROM "accounts" WHERE user_id = ? ORDER BY account_name ASC');
$accStmt->execute([$user_id]);
$accounts = $accStmt->fetchAll(PDO::FETCH_ASSOC);
$total_balance = array_sum(array_column($accounts, 'balance'));



$acc_opt = $_POST['acc_opt'] ?? '';

if($acc_opt==='new_account'){
    $account_name = $_POST['account_name'] ?? '';
    $balance = $_POST['initial_balance'] ?? 0;

    $insertStmt = $pdo->prepare('INSERT INTO "accounts" (user_id, account_name, balance) VALUES (?, ?, ?)');
    $insertStmt->execute([$user_id, $account_name, $balance]);
    $newAccId = $pdo->lastInsertId();

    $sqlCat = 'INSERT INTO "categories" (user_id, account_id, category_name, type) 
            VALUES (?, ?, \'Food\', \'expense\'),
                    (?, ?, \'Transportation\', \'expense\'),
                    (?, ?, \'Gift\', \'expense\'),
                    (?, ?, \'Other\', \'expense\'),
                    (?, ?, \'Salary\', \'income\'),
                    (?, ?, \'Allowance\', \'income\'),
                    (?, ?, \'Other\', \'income\')';
    $stmt = $pdo->prepare($sqlCat);
    $stmt->execute([
        $user_id, $newAccId, 
        $user_id, $newAccId, 
        $user_id, $newAccId, 
        $user_id, $newAccId, 
        $user_id, $newAccId, 
        $user_id, $newAccId, 
        $user_id, $newAccId
    ]);



    header("Location: " . $_SERVER['PHP_SELF']);
    exit();
}

if($acc_opt==='save_account'){
    $acc_id = $_POST['account_id'] ?? null;
    $account_name = $_POST['account_name'] ?? '';
    $balance = $_POST['balance'] ?? 0;

    if ($acc_id) {
        $updateStmt = $pdo->prepare('UPDATE "accounts" SET account_name = ?, balance = ? WHERE account_id = ? AND user_id = ?');
        $updateStmt->execute([$account_name, $balance, $acc_id, $user_id]);
    }

    header("Location: " . $_SERVER['PHP_SELF']);
    exit();
}

if($acc_opt==='delete_account'){
    $acc_id = $_POST['account_id'] ?? null;

    if ($acc_id) {
        $pdo->beginTransaction();
        try {
            $deleteTrans = $pdo->prepare('DELETE FROM transactions WHERE account_id = ? AND user_id = ?');
            $deleteTrans->execute([$acc_id, $user_id]);

            $deleteCat = $pdo->prepare('DELETE FROM categories WHERE account_id = ? AND user_id = ?');
            $deleteCat->execute([$acc_id, $user_id]);

            $deleteAcc = $pdo->prepare('DELETE FROM accounts WHERE account_id = ? AND user_id = ?');
            $deleteAcc->execute([$acc_id, $user_id]);

            $pdo->commit();
        } catch (Exception $e) {
            $pdo->rollBack();
            echo "Error deleting: " . $e->getMessage();
        }
    }

    header("Location: " . $_SERVER['PHP_SELF']);
    exit();
}



switch ($acc_opt) {
    case 'add_account':
        $page = 'add_account';
        break;
    case 'edit_account':
        $page = 'edit_account';
        $acc_id = $_POST['account_id'] ?? null;
        if ($acc_id) {
            $accStmt = $pdo->prepare('SELECT * FROM "accounts" WHERE account_id = ? AND user_id = ?');
            $accStmt->execute([$acc_id, $user_id]);
            $acc = $accStmt->fetch(PDO::FETCH_ASSOC);
        }
        break;
    case 'view_transactions':
        $page = 'view_transactions';
        $acc_id = $_POST['account_id'] ?? null;
        if ($acc_id) {
            $accStmt = $pdo->prepare('SELECT * FROM "accounts" WHERE account_id = ? AND user_id = ?');
            $accStmt->execute([$acc_id, $user_id]);
            $acc = $accStmt->fetch(PDO::FETCH_ASSOC);

            $transStmt = $pdo->prepare('SELECT * FROM transactions WHERE account_id = ? AND user_id = ? ORDER BY transaction_date DESC');
            $transStmt->execute([$acc_id, $user_id]);
            $transactions = $transStmt->fetchAll(PDO::FETCH_ASSOC);
        }
        break;
    case 'back':
        $page = 'acc_overview';
        break;
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Document</title>
</head>
<body>
    <?php include 'index.php'; ?>
    <p>Logged in as <?= htmlspecialchars($_SESSION['user_id'] ?? 'guest') ?></p>
    <?php if ($page === 'acc_overview'): ?>
        <?php foreach ($accounts as $acc): ?>
            <div class="account_container" style="display: flex; gap: 10%;">
                <p><?= htmlspecialchars($acc['account_name']) ?>: ₱ <?= number_format($acc['balance'], 2) ?></p>
                <form action="" method="post">
                    <input type="hidden" name="account_id" value="<?= $acc['account_id'] ?>">
                    <button type="submit" name="acc_opt" value="edit_account">Edit</button>
                    <button type="submit" name="acc_opt" value="delete_account">Delete</button>
                    <button type="submit" name="acc_opt" value="view_transactions" formnovalidate>View Transactions</button>
                </form>
            </div>
        <?php endforeach; ?>
        <form action="" method="post">
            <button type="submit" name="acc_opt" value="add_account">Add Account</button>
        </form>
    <?php elseif ($page === 'edit_account'): ?>
        <h2>Edit Account</h2>
        <form action="" method="post">
            <input type="hidden" name="account_id" value="<?= $acc['account_id'] ?>">
            <input type="text" name="account_name" value="<?php echo htmlspecialchars($acc['account_name']) ?>" required>
            <input type="number" name="balance" value="<?php echo htmlspecialchars($acc['balance']) ?>" step="0.01" required>
            <button type="submit" name="acc_opt" value="save_account">Save Account</button>
            <button type="submit" name="acc_opt" value="back" formnovalidate>Back</button>
        </form>
    <?php elseif($page === 'add_account'): ?>
        <h2>Add Account</h2>
        <form action="" method="post">
            <input type="text" name="account_name" placeholder="Account Name" required>
            <input type="number" name="initial_balance" placeholder="Initial Balance" step="0.01" required>
            <button type="submit" name="acc_opt" value="new_account">Save Account</button>
            <button type="submit" name="acc_opt" value="back" formnovalidate>Back</button>
        </form>
    <?php elseif($page === 'view_transactions'): ?>
        <h2>Transactions for <?= htmlspecialchars($acc['account_name']) ?></h2>
        <form method="POST">
            <input type="hidden" name="account_id" value="<?= $acc['account_id'] ?>">
            <button type="submit" name="acc_opt" value="back" formnovalidate>Back</button>
        </form>
        <?php foreach($transactions as $trans): 
            $title = htmlspecialchars($trans['title']);
            $amount = htmlspecialchars($trans['amount']);
            $transaction_date = htmlspecialchars($trans['transaction_date']);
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
            <p><?php echo $type ?></p>
            <form method="POST">
                <button type="submit" name="edit" value="edit">Edit</button>
                <button type="submit" name="edit" value="delete">Delete</button>
            </form>
        </div>
        <hr>
        <?php endforeach; ?>
    <?php endif; ?>

</body>
</html>