<?php
require_once 'includes/db_config.php';

$database = new Database();
$userManager = new UserManager($database);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = $_POST['email'] ?? '';
    $password = $_POST['password'] ?? '';
    
    $result = $userManager->login($email, $password);

    if ($result['success']) {
        header("Location: dashboard.php");
        exit();
    } else {
        echo $result['message'];
    }
}
?>
