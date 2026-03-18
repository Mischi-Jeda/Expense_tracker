<?php
require 'pdo.php';
session_start();

$error = '';

if (isset($_POST['option'])) {
    $_SESSION['act'] = ($_POST['option'] === 'register_tab') ? 'register' : 'login';
}

if (!isset($_SESSION['act'])) {
    $_SESSION['act'] = 'login';
}

if (isset($_POST['login'])){
    $userInput = trim($_POST['username'] ?? '');
    $passInput = trim($_POST['password'] ?? '');

    if (empty($userInput) || empty($passInput)) {
        $error = "Please enter both username and password.";
    } else {
        $sql = 'SELECT user_id, username, password FROM "users" WHERE username = :username';
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':username' => $userInput]);
        $fetchedUser = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($fetchedUser && password_verify($passInput, $fetchedUser['password'])){
            session_regenerate_id(true);
            $_SESSION['username'] = $fetchedUser['username'];
            $_SESSION['user_id'] = $fetchedUser['user_id'];
            $_SESSION['logged_in'] = true;
            header('Location: dashboard.php');
            exit;
        } else {
            $error = "Invalid username or password.";
        }
    }
}

if (isset($_POST['register'])){
    $firstName = trim($_POST['first_name'] ?? '');
    $lastName = trim($_POST['last_name'] ?? '');
    $userName = trim($_POST['username'] ?? '');
    $pass = trim($_POST['password'] ?? '');
    $confPass = trim($_POST['confirm_password'] ?? '');

    if (empty($firstName) || empty($lastName) || empty($userName) || empty($pass)){
        $error = "Error: All fields are required.";
    } else if ($pass !== $confPass){
        $error = "Error: Passwords do not match.";
    }

    if (empty($error)) {
        $hashedPass = password_hash($pass, PASSWORD_DEFAULT);
        try {
            $pdo->beginTransaction();
            
            $sqlUser = 'INSERT INTO "users" (first_name, last_name, username, password) VALUES (?,?,?,?)';
            $stmt = $pdo->prepare($sqlUser);
            $stmt->execute([$firstName, $lastName, $userName, $hashedPass]);

    
            $sqlAcc = 'INSERT INTO "accounts" (user_id, account_name, balance) 
                       VALUES ((SELECT user_id FROM "users" WHERE username = ?), \'Cash\', 0)';
            $stmt = $pdo->prepare($sqlAcc);
            $stmt->execute([$userName]);

            $getUserId = $pdo->prepare('SELECT user_id FROM "users" WHERE username = ?');
            $getUserId->execute([$userName]);
            $newId = $getUserId->fetchColumn();

            $getAccId = $pdo->prepare('SELECT account_id FROM "accounts" WHERE user_id = ? AND account_name = \'Cash\'');
            $getAccId->execute([$newId]);
            $newAccId = $getAccId->fetchColumn();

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
                $newId, $newAccId, 
                $newId, $newAccId, 
                $newId, $newAccId, 
                $newId, $newAccId, 
                $newId, $newAccId, 
                $newId, $newAccId, 
                $newId, $newAccId
            ]);


            $pdo->commit();
            $error = "Registration successful! You can now log in.";
            $_SESSION['act'] = 'login';
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = "Database Error: " . $e->getMessage();
        } 
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Login / Register</title>
</head>
<body>
    <?php if ($error): ?>
        <div>
            <?php echo $error; ?>
        </div>
    <?php endif; ?>

    <form method="POST">
        <button type="submit" name="option" value="login_tab" <?= $_SESSION['act'] === 'login' ? 'disabled' : ''; ?>>Login</button>
        <button type="submit" name="option" value="register_tab" <?= $_SESSION['act'] === 'register' ? 'disabled' : ''; ?>>Register</button>
    </form>

    <hr>

    <?php if ($_SESSION['act'] === 'login'): ?>
        <h2>Login Form</h2>
        <form method="POST">
            <label>Username:</label>
            <input type="text" name="username" required>
            <br><br>
            <label>Password:</label>
            <input type="password" name="password" required>
            <br><br>
            <button type="submit" name="login">Login</button>
        </form>
    <?php else: ?>
        <h2>Register Form</h2>
        <form method="POST">
            <input type="text" name="first_name" placeholder="First Name" required><br><br>
            <input type="text" name="last_name" placeholder="Last Name" required><br><br>
            <input type="text" name="username" placeholder="Username" required><br><br>
            <input type="password" name="password" placeholder="Password" required><br><br>
            <input type="password" name="confirm_password" placeholder="Confirm Password" required><br><br>
            <button type="submit" name="register">Register</button>
        </form>
    <?php endif; ?>
    
</body>
</html>