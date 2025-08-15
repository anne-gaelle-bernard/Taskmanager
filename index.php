<?php
session_start();

// Database Configuration
class Database {
    private $host = 'localhost';
    private $username = 'root';
    private $password = '';
    private $database = 'taskmaster_db';
    private $connection;
    
    public function __construct() {
        $this->connect();
        $this->createTables();
    }
    
    private function connect() {
        try {
            $this->connection = new PDO(
                "mysql:host={$this->host};dbname={$this->database};charset=utf8mb4",
                $this->username,
                $this->password,
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
            );
        } catch(PDOException $e) {
            // Try to create database if it doesn't exist
            try {
                $temp_conn = new PDO("mysql:host={$this->host}", $this->username, $this->password);
                $temp_conn->exec("CREATE DATABASE IF NOT EXISTS {$this->database} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                $this->connection = new PDO(
                    "mysql:host={$this->host};dbname={$this->database};charset=utf8mb4",
                    $this->username,
                    $this->password,
                    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
                );
            } catch(PDOException $e) {
                die("Database connection failed: " . $e->getMessage());
            }
        }
    }
    
    private function createTables() {
        // Users table
        $this->connection->exec("
            CREATE TABLE IF NOT EXISTS users (
                id INT AUTO_INCREMENT PRIMARY KEY,
                username VARCHAR(50) UNIQUE NOT NULL,
                email VARCHAR(100) UNIQUE NOT NULL,
                password VARCHAR(255) NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");
        
        // Categories table
        $this->connection->exec("
            CREATE TABLE IF NOT EXISTS categories (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                name VARCHAR(100) NOT NULL,
                color VARCHAR(7) DEFAULT '#007bff',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            )
        ");
        
        // Tasks table
        $this->connection->exec("
            CREATE TABLE IF NOT EXISTS tasks (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                category_id INT NULL,
                title VARCHAR(255) NOT NULL,
                description TEXT,
                due_date DATE NULL,
                priority ENUM('low', 'medium', 'high') DEFAULT 'medium',
                status ENUM('todo', 'in_progress', 'completed') DEFAULT 'todo',
                image_path VARCHAR(500) NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                completed_at TIMESTAMP NULL,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL
            )
        ");
        
        // Comments table
        $this->connection->exec("
            CREATE TABLE IF NOT EXISTS task_comments (
                id INT AUTO_INCREMENT PRIMARY KEY,
                task_id INT NOT NULL,
                user_id INT NOT NULL,
                comment TEXT NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE CASCADE,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            )
        ");
    }
    
    public function getConnection() {
        return $this->connection;
    }
}

// User Management Class
class UserManager {
    private $db;
    
    public function __construct($database) {
        $this->db = $database->getConnection();
    }
    
    public function register($username, $email, $password) {
        // Input validation
        if (empty($username) || empty($email) || empty($password)) {
            return ['success' => false, 'message' => 'All fields are required.'];
        }
        
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'message' => 'Please enter a valid email address.'];
        }
        
        if (strlen($password) < 6) {
            return ['success' => false, 'message' => 'Password must be at least 6 characters long.'];
        }
        
        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
        
        try {
            $stmt = $this->db->prepare("INSERT INTO users (username, email, password) VALUES (?, ?, ?)");
            $result = $stmt->execute([$username, $email, $hashedPassword]);
            
            if ($result) {
                $userId = $this->db->lastInsertId();
                $this->createDefaultCategories($userId);
                return ['success' => true, 'message' => 'Registration successful! Please log in.'];
            }
        } catch(PDOException $e) {
            if ($e->getCode() == 23000) {
                return ['success' => false, 'message' => 'Username or email already exists.'];
            }
            return ['success' => false, 'message' => 'Registration failed. Please try again.'];
        }
        
        return ['success' => false, 'message' => 'Registration failed. Please try again.'];
    }
    
    private function createDefaultCategories($userId) {
        $categories = [
            ['Personal', '#28a745'],
            ['Work', '#007bff'],
            ['Shopping', '#ffc107'],
            ['Health', '#dc3545']
        ];
        
        $stmt = $this->db->prepare("INSERT INTO categories (user_id, name, color) VALUES (?, ?, ?)");
        foreach($categories as $category) {
            $stmt->execute([$userId, $category[0], $category[1]]);
        }
    }
    
    public function login($email, $password) {
        // Input validation
        if (empty($email) || empty($password)) {
            return ['success' => false, 'message' => 'Email and password are required.'];
        }
        
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'message' => 'Please enter a valid email address.'];
        }
        
        try {
            $stmt = $this->db->prepare("SELECT * FROM users WHERE email = ?");
            $stmt->execute([$email]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if($user && password_verify($password, $user['password'])) {
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['username'] = $user['username'];
                $_SESSION['email'] = $user['email'];
                return ['success' => true, 'message' => 'Login successful!'];
            }
            
            return ['success' => false, 'message' => 'Invalid email or password.'];
        } catch(PDOException $e) {
            return ['success' => false, 'message' => 'Login failed. Please try again.'];
        }
    }
    
    public function logout() {
        session_destroy();
    }
    
    public function isLoggedIn() {
        return isset($_SESSION['user_id']);
    }
    
    public function getCurrentUser() {
        if ($this->isLoggedIn()) {
            return $_SESSION;
        }
        return null;
    }
}

// Task Management Class
class TaskManager {
    private $db;
    
    public function __construct($database) {
        $this->db = $database->getConnection();
    }
    
    public function createTask($userId, $title, $description, $dueDate, $priority, $categoryId, $imagePath = null) {
        // Input validation
        if (empty($title)) {
            return ['success' => false, 'message' => 'Task title is required.'];
        }
        
        if (!in_array($priority, ['low', 'medium', 'high'])) {
            $priority = 'medium';
        }
        
        try {
            $stmt = $this->db->prepare("
                INSERT INTO tasks (user_id, title, description, due_date, priority, category_id, image_path) 
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            $result = $stmt->execute([
                $userId, 
                $title, 
                $description, 
                $dueDate ?: null, 
                $priority, 
                $categoryId ?: null, 
                $imagePath
            ]);
            return ['success' => $result, 'message' => $result ? 'Task created successfully!' : 'Failed to create task.'];
        } catch(PDOException $e) {
            return ['success' => false, 'message' => 'Failed to create task. Please try again.'];
        }
    }
    
    public function getTasks($userId, $filter = 'all', $search = '', $categoryId = null) {
        $sql = "
            SELECT t.*, c.name as category_name, c.color as category_color 
            FROM tasks t 
            LEFT JOIN categories c ON t.category_id = c.id 
            WHERE t.user_id = ?
        ";
        $params = [$userId];
        
        // Apply filters
        switch($filter) {
            case 'completed':
                $sql .= " AND t.status = 'completed'";
                break;
            case 'pending':
                $sql .= " AND t.status != 'completed'";
                break;
            case 'overdue':
                $sql .= " AND t.due_date < CURDATE() AND t.status != 'completed'";
                break;
        }
        
        // Apply search
        if($search) {
            $sql .= " AND (t.title LIKE ? OR t.description LIKE ?)";
            $searchTerm = "%$search%";
            $params[] = $searchTerm;
            $params[] = $searchTerm;
        }
        
        // Apply category filter
        if($categoryId) {
            $sql .= " AND t.category_id = ?";
            $params[] = $categoryId;
        }
        
        $sql .= " ORDER BY 
            CASE t.priority WHEN 'high' THEN 1 WHEN 'medium' THEN 2 ELSE 3 END,
            t.due_date ASC, t.created_at DESC
        ";
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    public function getTask($id, $userId) {
        $stmt = $this->db->prepare("
            SELECT t.*, c.name as category_name, c.color as category_color 
            FROM tasks t 
            LEFT JOIN categories c ON t.category_id = c.id 
            WHERE t.id = ? AND t.user_id = ?
        ");
        $stmt->execute([$id, $userId]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
    
    public function updateTask($id, $userId, $data) {
        // Fetch current task data to fill in missing fields
        $currentTask = $this->getTask($id, $userId);
        if (!$currentTask) {
            return ['success' => false, 'message' => 'Task not found.'];
        }
        
        // Use current values as defaults if not provided
        $title = !empty($data['title']) ? $data['title'] : $currentTask['title'];
        $description = isset($data['description']) ? $data['description'] : $currentTask['description'];
        $dueDate = isset($data['due_date']) ? $data['due_date'] : $currentTask['due_date'];
        $priority = !empty($data['priority']) ? $data['priority'] : $currentTask['priority'];
        $categoryId = isset($data['category_id']) ? $data['category_id'] : $currentTask['category_id'];
        $status = !empty($data['status']) ? $data['status'] : $currentTask['status'];
        
        // Validate inputs
        if (empty($title)) {
            return ['success' => false, 'message' => 'Task title is required.'];
        }
        
        if (!in_array($priority, ['low', 'medium', 'high'])) {
            $priority = 'medium';
        }
        
        if (!in_array($status, ['todo', 'in_progress', 'completed'])) {
            $status = 'todo';
        }
        
        try {
            $completedAt = ($status === 'completed' && $currentTask['status'] !== 'completed') ? date('Y-m-d H:i:s') : $currentTask['completed_at'];
            
            $stmt = $this->db->prepare("
                UPDATE tasks 
                SET title = ?, description = ?, due_date = ?, priority = ?, category_id = ?, status = ?, completed_at = ? 
                WHERE id = ? AND user_id = ?
            ");
            
            $result = $stmt->execute([
                $title, 
                $description, 
                $dueDate ?: null, 
                $priority, 
                $categoryId ?: null, 
                $status,
                $completedAt,
                $id, 
                $userId
            ]);
            
            return ['success' => $result, 'message' => $result ? 'Task updated successfully!' : 'Failed to update task.'];
        } catch(PDOException $e) {
            return ['success' => false, 'message' => 'Failed to update task. Please try again.'];
        }
    }
    
    public function deleteTask($id, $userId) {
        try {
            // Get task details to delete image
            $task = $this->getTask($id, $userId);
            if ($task && $task['image_path'] && file_exists($task['image_path'])) {
                unlink($task['image_path']);
            }
            
            $stmt = $this->db->prepare("DELETE FROM tasks WHERE id = ? AND user_id = ?");
            $result = $stmt->execute([$id, $userId]);
            return ['success' => $result, 'message' => $result ? 'Task deleted successfully!' : 'Failed to delete task.'];
        } catch(PDOException $e) {
            return ['success' => false, 'message' => 'Failed to delete task. Please try again.'];
        }
    }
    
    public function getTaskStats($userId) {
        $stmt = $this->db->prepare("
            SELECT 
                COUNT(*) as total,
                SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed,
                SUM(CASE WHEN status = 'todo' THEN 1 ELSE 0 END) as todo,
                SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) as in_progress,
                SUM(CASE WHEN due_date < CURDATE() AND status != 'completed' THEN 1 ELSE 0 END) as overdue
            FROM tasks WHERE user_id = ?
        ");
        $stmt->execute([$userId]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
    
    public function getCategories($userId) {
        $stmt = $this->db->prepare("SELECT * FROM categories WHERE user_id = ? ORDER BY name");
        $stmt->execute([$userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    public function addComment($taskId, $userId, $comment) {
        if (empty($comment)) {
            return ['success' => false, 'message' => 'Comment cannot be empty.'];
        }
        
        try {
            // Verify task belongs to user
            $task = $this->getTask($taskId, $userId);
            if (!$task) {
                return ['success' => false, 'message' => 'Task not found.'];
            }
            
            $stmt = $this->db->prepare("INSERT INTO task_comments (task_id, user_id, comment) VALUES (?, ?, ?)");
            $result = $stmt->execute([$taskId, $userId, $comment]);
            return ['success' => $result, 'message' => $result ? 'Comment added successfully!' : 'Failed to add comment.'];
        } catch(PDOException $e) {
            return ['success' => false, 'message' => 'Failed to add comment. Please try again.'];
        }
    }
    
    public function getComments($taskId) {
        $stmt = $this->db->prepare("
            SELECT tc.*, u.username 
            FROM task_comments tc 
            JOIN users u ON tc.user_id = u.id 
            WHERE tc.task_id = ? 
            ORDER BY tc.created_at DESC
        ");
        $stmt->execute([$taskId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    public function handleImageUpload($file) {
        $uploadDir = 'uploads/';
        if (!file_exists($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }
        
        $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        $maxSize = 5 * 1024 * 1024; // 5MB
        
        if (!in_array($file['type'], $allowedTypes)) {
            return ['success' => false, 'message' => 'Invalid file type. Only JPG, PNG, GIF, and WebP are allowed.'];
        }
        
        if ($file['size'] > $maxSize) {
            return ['success' => false, 'message' => 'File size too large. Maximum 5MB allowed.'];
        }
        
        $fileName = time() . '_' . preg_replace('/[^a-zA-Z0-9\._-]/', '', basename($file['name']));
        $uploadPath = $uploadDir . $fileName;
        
        if (move_uploaded_file($file['tmp_name'], $uploadPath)) {
            return ['success' => true, 'path' => $uploadPath];
        }
        
        return ['success' => false, 'message' => 'Failed to upload image.'];
    }
}

// Initialize application
$database = new Database();
$userManager = new UserManager($database);
$taskManager = new TaskManager($database);
$message = '';

// Handle AJAX requests
if (isset($_GET['ajax'])) {
    header('Content-Type: application/json');
    
    switch($_GET['ajax']) {
        case 'get_task':
            if ($userManager->isLoggedIn() && isset($_GET['id'])) {
                $user = $userManager->getCurrentUser();
                $task = $taskManager->getTask($_GET['id'], $user['user_id']);
                echo json_encode($task ?: []);
            } else {
                echo json_encode([]);
            }
            exit;
            
        case 'get_comments':
            if ($userManager->isLoggedIn() && isset($_GET['task_id'])) {
                $comments = $taskManager->getComments($_GET['task_id']);
                echo json_encode($comments);
            } else {
                echo json_encode([]);
            }
            exit;
    }
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    switch($action) {
        case 'register':
            if (isset($_POST['username'], $_POST['email'], $_POST['password'])) {
                $result = $userManager->register($_POST['username'], $_POST['email'], $_POST['password']);
                $message = $result['message'];
            } else {
                $message = 'All fields are required.';
            }
            break;
            
        case 'login':
            if (isset($_POST['email'], $_POST['password'])) {
                $result = $userManager->login($_POST['email'], $_POST['password']);
                $message = $result['message'];
                if ($result['success']) {
                    header('Location: ' . $_SERVER['PHP_SELF']);
                    exit;
                }
            } else {
                $message = 'Email and password are required.';
            }
            break;
            
        case 'logout':
            $userManager->logout();
            header('Location: ' . $_SERVER['PHP_SELF']);
            exit;
            
        case 'create_task':
            if ($userManager->isLoggedIn() && isset($_POST['title'])) {
                $user = $userManager->getCurrentUser();
                $imagePath = null;
                
                // Handle image upload
                if (isset($_FILES['task_image']) && $_FILES['task_image']['size'] > 0) {
                    $uploadResult = $taskManager->handleImageUpload($_FILES['task_image']);
                    if ($uploadResult['success']) {
                        $imagePath = $uploadResult['path'];
                    } else {
                        $message = $uploadResult['message'];
                        break;
                    }
                }
                
                $result = $taskManager->createTask(
                    $user['user_id'],
                    $_POST['title'],
                    $_POST['description'] ?? '',
                    $_POST['due_date'] ?? '',
                    $_POST['priority'] ?? 'medium',
                    $_POST['category_id'] ?? null,
                    $imagePath
                );
                $message = $result['message'];
            } else {
                $message = 'Please log in and provide a task title.';
            }
            break;
            
        case 'update_task':
            if ($userManager->isLoggedIn() && isset($_POST['task_id'])) {
                $user = $userManager->getCurrentUser();
                $result = $taskManager->updateTask($_POST['task_id'], $user['user_id'], $_POST);
                $message = $result['message'];
            } else {
                $message = 'Please log in and provide a valid task ID.';
            }
            break;
            
        case 'delete_task':
            if ($userManager->isLoggedIn() && isset($_POST['task_id'])) {
                $user = $userManager->getCurrentUser();
                $result = $taskManager->deleteTask($_POST['task_id'], $user['user_id']);
                $message = $result['message'];
            } else {
                $message = 'Please log in and provide a valid task ID.';
            }
            break;
            
        case 'add_comment':
            if ($userManager->isLoggedIn() && isset($_POST['task_id'], $_POST['comment'])) {
                $user = $userManager->getCurrentUser();
                $result = $taskManager->addComment($_POST['task_id'], $user['user_id'], $_POST['comment']);
                $message = $result['message'];
            } else {
                $message = 'Please log in and provide a valid task ID and comment.';
            }
            break;
    }
}

// Get current view parameters
$view = $_GET['view'] ?? 'tasks';
$filter = $_GET['filter'] ?? 'all';
$search = $_GET['search'] ?? '';
$categoryId = $_GET['category'] ?? null;

$isLoggedIn = $userManager->isLoggedIn();
$currentUser = $userManager->getCurrentUser();

// Initialize default values
$tasks = [];
$stats = ['total' => 0, 'completed' => 0, 'todo' => 0, 'in_progress' => 0, 'overdue' => 0];
$categories = [];

// Fetch data for logged-in users
if ($isLoggedIn) {
    $tasks = $taskManager->getTasks($currentUser['user_id'], $filter, $search, $categoryId);
    $stats = $taskManager->getTaskStats($currentUser['user_id']);
    $categories = $taskManager->getCategories($currentUser['user_id']);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>TaskMaster - Advanced To-Do List</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.0/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        /* Custom Styles */
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        .auth-container {
            max-width: 400px;
            margin: 50px auto;
            background: rgba(255, 255, 255, 0.95);
            padding: 40px;
            border-radius: 15px;
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.1);
            backdrop-filter: blur(10px);
        }

        .main-container {
            min-height: 100vh;
        }

        .sidebar {
            background: rgba(0, 0, 0, 0.8);
            color: white;
            min-height: 100vh;
            padding: 20px;
            backdrop-filter: blur(10px);
        }

        .main-content {
            background: rgba(255, 255, 255, 0.95);
            min-height: 100vh;
            padding: 30px;
        }

        .nav-item {
            padding: 12px 15px;
            margin: 5px 0;
            cursor: pointer;
            border-radius: 8px;
            transition: all 0.3s ease;
        }

        .nav-item:hover, .nav-item.active {
            background: rgba(255, 255, 255, 0.2);
            transform: translateX(5px);
        }

        .task-card {
            background: white;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.08);
            transition: all 0.3s ease;
            border-left: 4px solid #007bff;
        }

        .task-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.15);
        }

        .task-card.priority-high {
            border-left-color: #dc3545;
        }

        .task-card.priority-medium {
            border-left-color: #ffc107;
        }

        .task-card.priority-low {
            border-left-color: #28a745;
        }

        .task-card.completed {
            opacity: 0.7;
            background: #f8f9fa;
        }

        .task-card.overdue {
            border-left-color: #dc3545;
            background: #fff5f5;
        }

        .task-image {
            width: 100%;
            height: 150px;
            object-fit: cover;
            border-radius: 8px;
            margin: 10px 0;
        }

        .btn-custom {
            border-radius: 25px;
            padding: 10px 25px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 1px;
            transition: all 0.3s ease;
        }

        .btn-custom:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.2);
        }

        .kanban-column {
            background: rgba(248, 249, 250, 0.8);
            border-radius: 12px;
            padding: 15px;
            margin: 10px;
            min-height: 500px;
        }

        .kanban-header {
            font-weight: bold;
            padding: 10px;
            border-radius: 8px;
            margin-bottom: 15px;
            text-align: center;
        }

        .todo-header {
            background: #e3f2fd;
            color: #1976d2;
        }

        .progress-header {
            background: #fff3e0;
            color: #f57c00;
        }

        .done-header {
            background: #e8f5e8;
            color: #388e3c;
        }

        .stats-card {
            background: linear-gradient(135deg, #007bff 0%, #0056b3 100%);
            color: white;
            padding: 30px;
            border-radius: 15px;
            text-align: center;
            margin-bottom: 20px;
            transition: all 0.3s ease;
        }

        .stats-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.15);
        }

        .modal-content {
            border-radius: 15px;
            border: none;
        }

        .modal-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 15px 15px 0 0;
        }

        .alert {
            border-radius: 10px;
            border: none;
        }

        @media (max-width: 768px) {
            .sidebar {
                display: none !important;
            }
            
            .main-content {
                padding: 15px;
            }
            
            .auth-container {
                margin: 20px;
                padding: 30px;
            }
        }
    </style>
</head>
<body>

<?php if (!$isLoggedIn): ?>
<!-- Authentication Forms -->
<div class="auth-container">
    <div class="text-center mb-4">
        <h2><i class="fas fa-tasks"></i> TaskMaster</h2>
        <p class="text-muted">Your Ultimate To-Do List Manager</p>
    </div>
    
    <?php if ($message): ?>
        <div class="alert alert-info alert-dismissible fade show">
            <?= htmlspecialchars($message) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    
    <!-- Login Form -->
    <div id="loginForm">
        <h3 class="text-center mb-4">Welcome Back</h3>
        <form method="POST">
            <input type="hidden" name="action" value="login">
            <div class="mb-3">
                <input type="email" class="form-control" name="email" placeholder="Email Address" required>
            </div>
            <div class="mb-3">
                <input type="password" class="form-control" name="password" placeholder="Password" required>
            </div>
            <button type="submit" class="btn btn-primary btn-custom w-100">
                <i class="fas fa-sign-in-alt"></i> Sign In
            </button>
        </form>
        <p class="text-center mt-3">
            Don't have an account? 
            <a href="#" onclick="toggleAuthForm()" class="text-primary">Sign up here</a>
        </p>
    </div>
    
    <!-- Register Form -->
    <div id="registerForm" style="display: none;">
        <h3 class="text-center mb-4">Create Account</h3>
        <form method="POST">
            <input type="hidden" name="action" value="register">
            <div class="mb-3">
                <input type="text" class="form-control" name="username" placeholder="Username" required>
            </div>
            <div class="mb-3">
                <input type="email" class="form-control" name="email" placeholder="Email Address" required>
            </div>
            <div class="mb-3">
                <input type="password" class="form-control" name="password" placeholder="Password" required minlength="6">
            </div>
            <button type="submit" class="btn btn-success btn-custom w-100">
                <i class="fas fa-user-plus"></i> Create Account
            </button>
        </form>
        <p class="text-center mt-3">
            Already have an account? 
            <a href="#" onclick="toggleAuthForm()" class="text-primary">Sign in here</a>
        </p>
    </div>
</div>

<?php else: ?>
<!-- Main Application -->
<div class="main-container">
    <div class="row g-0">
        <!-- Sidebar -->
        <div class="col-md-3 sidebar">
            <div class="text-center mb-4">
                <h3><i class="fas fa-tasks"></i> TaskMaster</h3>
                <p class="small">Welcome, <?= htmlspecialchars($currentUser['username']) ?>!</p>
            </div>
            
            <!-- Navigation -->
            <div class="nav-item <?= $view === 'tasks' ? 'active' : '' ?>" onclick="changeView('tasks')">
                <i class="fas fa-list-ul me-2"></i> All Tasks
            </div>
            <div class="nav-item <?= $view === 'kanban' ? 'active' : '' ?>" onclick="changeView('kanban')">
                <i class="fas fa-columns me-2"></i> Kanban Board
            </div>
            <div class="nav-item <?= $view === 'stats' ? 'active' : '' ?>" onclick="changeView('stats')">
                <i class="fas fa-chart-bar me-2"></i> Statistics
            </div>
            
            <hr class="my-4" style="border-color: rgba(255,255,255,0.2);">
            
            <!-- Quick Filters -->
            <h5>Quick Filters</h5>
            <div class="nav-item" onclick="filterTasks('all')">
                <i class="fas fa-globe me-2"></i> All Tasks (<?= $stats['total'] ?>)
            </div>
            <div class="nav-item" onclick="filterTasks('pending')">
                <i class="fas fa-clock me-2"></i> Pending (<?= $stats['todo'] + $stats['in_progress'] ?>)
            </div>
            <div class="nav-item" onclick="filterTasks('completed')">
                <i class="fas fa-check-circle me-2"></i> Completed (<?= $stats['completed'] ?>)
            </div>
            <div class="nav-item" onclick="filterTasks('overdue')">
                <i class="fas fa-exclamation-triangle me-2"></i> Overdue (<?= $stats['overdue'] ?>)
            </div>
            
            <hr class="my-4" style="border-color: rgba(255,255,255,0.2);">
            
            <!-- Categories -->
            <h5>Categories</h5>
            <?php foreach($categories as $category): ?>
            <div class="nav-item" onclick="filterByCategory(<?= $category['id'] ?>)">
                <span class="badge me-2" style="background-color: <?= $category['color'] ?>">●</span>
                <?= htmlspecialchars($category['name']) ?>
            </div>
            <?php endforeach; ?>
            
            <div class="mt-4">
                <form method="POST" class="d-inline">
                    <input type="hidden" name="action" value="logout">
                    <button type="submit" class="btn btn-outline-light btn-sm">
                        <i class="fas fa-sign-out-alt"></i> Logout
                    </button>
                </form>
            </div>
        </div>
        
        <!-- Main Content -->
        <div class="col-md-9 main-content">
            <?php if ($message): ?>
                <div class="alert alert-info alert-dismissible fade show">
                    <?= htmlspecialchars($message) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <!-- Tasks View -->
            <?php if($view === 'tasks'): ?>
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h2><i class="fas fa-tasks me-2"></i> My Tasks</h2>
                <button class="btn btn-primary btn-custom" data-bs-toggle="modal" data-bs-target="#taskModal">
                    <i class="fas fa-plus"></i> Add Task
                </button>
            </div>
            
            <!-- Search and Filter -->
            <div class="row mb-4">
                <div class="col-md-8">
                    <div class="input-group">
                        <input type="text" class="form-control" id="searchInput" placeholder="Search tasks..." value="<?= htmlspecialchars($search) ?>">
                        <button class="btn btn-outline-secondary" onclick="searchTasks()">
                            <i class="fas fa-search"></i>
                        </button>
                    </div>
                </div>
                <div class="col-md-4">
                    <select class="form-select" id="categoryFilter" onchange="filterByCategory(this.value)">
                        <option value="">All Categories</option>
                        <?php foreach($categories as $category): ?>
                        <option value="<?= $category['id'] ?>" <?= $categoryId == $category['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($category['name']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            
            <!-- Task List -->
            <div class="row">
                <?php if(empty($tasks)): ?>
                    <div class="col-12 text-center py-5">
                        <i class="fas fa-clipboard-list fa-4x text-muted mb-3"></i>
                        <h4 class="text-muted">No tasks found</h4>
                        <p class="text-muted">Create your first task to get started!</p>
                    </div>
                <?php else: ?>
                    <?php foreach($tasks as $task): ?>
                    <div class="col-md-6 col-lg-4">
                        <div class="task-card priority-<?= $task['priority'] ?> <?= $task['status'] === 'completed' ? 'completed' : '' ?> <?= ($task['due_date'] && $task['due_date'] < date('Y-m-d') && $task['status'] !== 'completed') ? 'overdue' : '' ?>">
                            <div class="d-flex justify-content-between align-items-start mb-2">
                                <h5 class="mb-1 <?= $task['status'] === 'completed' ? 'text-decoration-line-through' : '' ?>">
                                    <?= htmlspecialchars($task['title']) ?>
                                </h5>
                                <div class="dropdown">
                                    <button class="btn btn-sm btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown">
                                        <i class="fas fa-ellipsis-v"></i>
                                    </button>
                                    <ul class="dropdown-menu">
                                        <li><a class="dropdown-item" href="#" onclick="editTask(<?= $task['id'] ?>)"><i class="fas fa-edit"></i> Edit</a></li>
                                        <li><a class="dropdown-item" href="#" onclick="viewComments(<?= $task['id'] ?>)"><i class="fas fa-comments"></i> Comments</a></li>
                                        <li><hr class="dropdown-divider"></li>
                                        <li><a class="dropdown-item text-danger" href="#" onclick="deleteTask(<?= $task['id'] ?>)"><i class="fas fa-trash"></i> Delete</a></li>
                                    </ul>
                                </div>
                            </div>
                            
                            <?php if($task['category_name']): ?>
                            <span class="badge mb-2" style="background-color: <?= $task['category_color'] ?>">
                                <?= htmlspecialchars($task['category_name']) ?>
                            </span>
                            <?php endif; ?>
                            
                            <?php if($task['description']): ?>
                            <p class="text-muted small mb-2"><?= nl2br(htmlspecialchars($task['description'])) ?></p>
                            <?php endif; ?>
                            
                            <?php if($task['image_path'] && file_exists($task['image_path'])): ?>
                            <img src="<?= htmlspecialchars($task['image_path']) ?>" alt="Task image" class="task-image">
                            <?php endif; ?>
                            
                            <div class="d-flex justify-content-between align-items-center mt-3">
                                <div>
                                    <span class="badge bg-<?= $task['priority'] === 'high' ? 'danger' : ($task['priority'] === 'medium' ? 'warning text-dark' : 'success') ?>">
                                        <?= ucfirst($task['priority']) ?>
                                    </span>
                                    <span class="badge bg-<?= $task['status'] === 'completed' ? 'success' : ($task['status'] === 'in_progress' ? 'info' : 'secondary') ?>">
                                        <?= ucfirst(str_replace('_', ' ', $task['status'])) ?>
                                    </span>
                                </div>
                                <?php if($task['due_date']): ?>
                                <small class="text-<?= ($task['due_date'] < date('Y-m-d') && $task['status'] !== 'completed') ? 'danger' : 'muted' ?>">
                                    <i class="fas fa-calendar-alt"></i> <?= date('M j', strtotime($task['due_date'])) ?>
                                </small>
                                <?php endif; ?>
                            </div>
                            
                            <?php if($task['status'] !== 'completed'): ?>
                            <div class="mt-2">
                                <button class="btn btn-sm btn-success" onclick="markComplete(<?= $task['id'] ?>)">
                                    <i class="fas fa-check"></i> Mark Complete
                                </button>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            
            <!-- Kanban View -->
            <?php elseif($view === 'kanban'): ?>
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h2><i class="fas fa-columns me-2"></i> Kanban Board</h2>
                <button class="btn btn-primary btn-custom" data-bs-toggle="modal" data-bs-target="#taskModal">
                    <i class="fas fa-plus"></i> Add Task
                </button>
            </div>
            
            <div class="row">
                <?php 
                $todoTasks = array_filter($tasks, fn($task) => $task['status'] === 'todo');
                $progressTasks = array_filter($tasks, fn($task) => $task['status'] === 'in_progress');
                $completedTasks = array_filter($tasks, fn($task) => $task['status'] === 'completed');
                ?>
                
                <!-- To Do Column -->
                <div class="col-md-4">
                    <div class="kanban-column" data-status="todo">
                        <div class="kanban-header todo-header">
                            <i class="fas fa-list-ul"></i> To Do (<?= count($todoTasks) ?>)
                        </div>
                        <?php foreach($todoTasks as $task): ?>
                        <div class="task-card priority-<?= $task['priority'] ?>" draggable="true" data-task-id="<?= $task['id'] ?>">
                            <h6><?= htmlspecialchars($task['title']) ?></h6>
                            <?php if($task['description']): ?>
                            <p class="small text-muted"><?= htmlspecialchars(substr($task['description'], 0, 100)) ?><?= strlen($task['description']) > 100 ? '...' : '' ?></p>
                            <?php endif; ?>
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="badge bg-<?= $task['priority'] === 'high' ? 'danger' : ($task['priority'] === 'medium' ? 'warning text-dark' : 'success') ?>">
                                    <?= ucfirst($task['priority']) ?>
                                </span>
                                <?php if($task['due_date']): ?>
                                <small class="text-muted">
                                    <i class="fas fa-calendar-alt"></i> <?= date('M j', strtotime($task['due_date'])) ?>
                                </small>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                
                <!-- In Progress Column -->
                <div class="col-md-4">
                    <div class="kanban-column" data-status="in_progress">
                        <div class="kanban-header progress-header">
                            <i class="fas fa-spinner"></i> In Progress (<?= count($progressTasks) ?>)
                        </div>
                        <?php foreach($progressTasks as $task): ?>
                        <div class="task-card priority-<?= $task['priority'] ?>" draggable="true" data-task-id="<?= $task['id'] ?>">
                            <h6><?= htmlspecialchars($task['title']) ?></h6>
                            <?php if($task['description']): ?>
                            <p class="small text-muted"><?= htmlspecialchars(substr($task['description'], 0, 100)) ?><?= strlen($task['description']) > 100 ? '...' : '' ?></p>
                            <?php endif; ?>
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="badge bg-<?= $task['priority'] === 'high' ? 'danger' : ($task['priority'] === 'medium' ? 'warning text-dark' : 'success') ?>">
                                    <?= ucfirst($task['priority']) ?>
                                </span>
                                <?php if($task['due_date']): ?>
                                <small class="text-muted">
                                    <i class="fas fa-calendar-alt"></i> <?= date('M j', strtotime($task['due_date'])) ?>
                                </small>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                
                <!-- Done Column -->
                <div class="col-md-4">
                    <div class="kanban-column" data-status="completed">
                        <div class="kanban-header done-header">
                            <i class="fas fa-check-circle"></i> Done (<?= count($completedTasks) ?>)
                        </div>
                        <?php foreach($completedTasks as $task): ?>
                        <div class="task-card completed" draggable="true" data-task-id="<?= $task['id'] ?>">
                            <h6 class="text-decoration-line-through"><?= htmlspecialchars($task['title']) ?></h6>
                            <?php if($task['description']): ?>
                            <p class="small text-muted"><?= htmlspecialchars(substr($task['description'], 0, 100)) ?><?= strlen($task['description']) > 100 ? '...' : '' ?></p>
                            <?php endif; ?>
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="badge bg-success">Completed</span>
                                <?php if($task['completed_at']): ?>
                                <small class="text-muted">
                                    <i class="fas fa-check"></i> <?= date('M j', strtotime($task['completed_at'])) ?>
                                </small>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            
            <!-- Statistics View -->
            <?php elseif($view === 'stats'): ?>
            <h2><i class="fas fa-chart-bar me-2"></i> Task Statistics</h2>
            
            <div class="row mb-4">
                <div class="col-md-3">
                    <div class="stats-card">
                        <i class="fas fa-tasks fa-2x mb-2"></i>
                        <h3><?= $stats['total'] ?></h3>
                        <p>Total Tasks</p>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="stats-card" style="background: linear-gradient(135deg, #28a745 0%, #20c997 100%);">
                        <i class="fas fa-check-circle fa-2x mb-2"></i>
                        <h3><?= $stats['completed'] ?></h3>
                        <p>Completed</p>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="stats-card" style="background: linear-gradient(135deg, #ffc107 0%, #fd7e14 100%);">
                        <i class="fas fa-clock fa-2x mb-2"></i>
                        <h3><?= $stats['todo'] + $stats['in_progress'] ?></h3>
                        <p>Pending</p>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="stats-card" style="background: linear-gradient(135deg, #dc3545 0%, #e83e8c 100%);">
                        <i class="fas fa-exclamation-triangle fa-2x mb-2"></i>
                        <h3><?= $stats['overdue'] ?></h3>
                        <p>Overdue</p>
                    </div>
                </div>
            </div>
            
            <div class="row">
                <div class="col-md-6">
                    <div class="card">
                        <div class="card-body">
                            <h5 class="card-title">Completion Rate</h5>
                            <?php $completionRate = $stats['total'] > 0 ? round(($stats['completed'] / $stats['total']) * 100) : 0; ?>
                            <div class="progress mb-3" style="height: 20px;">
                                <div class="progress-bar bg-success" style="width: <?= $completionRate ?>%">
                                    <?= $completionRate ?>%
                                </div>
                            </div>
                            <p class="text-muted">You've completed <?= $stats['completed'] ?> out of <?= $stats['total'] ?> tasks.</p>
                        </div>
                    </div>
                </div>
                
                <div class="col-md-6">
                    <div class="card">
                        <div class="card-body">
                            <h5 class="card-title">Task Distribution by Category</h5>
                            <?php foreach($categories as $category): 
                                $categoryTasks = array_filter($tasks, fn($task) => $task['category_id'] == $category['id']);
                                $count = count($categoryTasks);
                                if($count > 0):
                            ?>
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span>
                                    <span class="badge me-2" style="background-color: <?= $category['color'] ?>">●</span>
                                    <?= htmlspecialchars($category['name']) ?>
                                </span>
                                <span class="badge bg-secondary"><?= $count ?></span>
                            </div>
                            <?php endif; endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Task Modal -->
<div class="modal fade" id="taskModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="fas fa-plus-circle me-2"></i>
                    <span id="modalTitle">Add New Task</span>
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form id="taskForm" method="POST" enctype="multipart/form-data">
                <div class="modal-body">
                    <input type="hidden" name="action" id="formAction" value="create_task">
                    <input type="hidden" name="task_id" id="taskId">
                    
                    <div class="row">
                        <div class="col-md-8">
                            <div class="mb-3">
                                <label class="form-label">Task Title *</label>
                                <input type="text" class="form-control" name="title" id="taskTitle" required>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="mb-3">
                                <label class="form-label">Priority</label>
                                <select class="form-select" name="priority" id="taskPriority">
                                    <option value="low">Low</option>
                                    <option value="medium" selected>Medium</option>
                                    <option value="high">High</option>
                                </select>
                            </div>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <textarea class="form-control" name="description" id="taskDescription" rows="3"></textarea>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Due Date</label>
                                <input type="date" class="form-control" name="due_date" id="taskDueDate">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Category</label>
                                <select class="form-select" name="category_id" id="taskCategory">
                                    <option value="">No Category</option>
                                    <?php foreach($categories as $category): ?>
                                    <option value="<?= $category['id'] ?>"><?= htmlspecialchars($category['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Task Image</label>
                                <input type="file" class="form-control" name="task_image" accept="image/*">
                                <small class="text-muted">Optional: Add an image to your task (JPG, PNG, GIF, WebP - Max 5MB)</small>
                            </div>
                        </div>
                        <div class="col-md-6" id="statusField" style="display: none;">
                            <div class="mb-3">
                                <label class="form-label">Status</label>
                                <select class="form-select" name="status" id="taskStatus">
                                    <option value="todo">To Do</option>
                                    <option value="in_progress">In Progress</option>
                                    <option value="completed">Completed</option>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary" id="submitBtn">
                        <i class="fas fa-save"></i> Save Task
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Comments Modal -->
<div class="modal fade" id="commentsModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="fas fa-comments me-2"></i>
                    Task Comments
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div id="commentsList">
                    <div class="text-center">
                        <div class="spinner-border" role="status">
                            <span class="visually-hidden">Loading...</span>
                        </div>
                    </div>
                </div>
                <hr>
                <form id="commentForm" method="POST">
                    <input type="hidden" name="action" value="add_comment">
                    <input type="hidden" name="task_id" id="commentTaskId">
                    <div class="mb-3">
                        <textarea class="form-control" name="comment" placeholder="Add a comment..." rows="3" required></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm">
                        <i class="fas fa-plus"></i> Add Comment
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Scripts -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.0/js/bootstrap.bundle.min.js"></script>
<script>
// Authentication functions
function toggleAuthForm() {
    const loginForm = document.getElementById('loginForm');
    const registerForm = document.getElementById('registerForm');
    
    if(loginForm.style.display === 'none') {
        loginForm.style.display = 'block';
        registerForm.style.display = 'none';
    } else {
        loginForm.style.display = 'none';
        registerForm.style.display = 'block';
    }
}

// Navigation functions
function changeView(view) {
    window.location.href = `?view=${view}`;
}

function filterTasks(filter) {
    window.location.href = `?view=tasks&filter=${filter}`;
}

function filterByCategory(categoryId) {
    const params = new URLSearchParams(window.location.search);
    if(categoryId) {
        params.set('category', categoryId);
    } else {
        params.delete('category');
    }
    params.set('view', 'tasks');
    window.location.href = `?${params.toString()}`;
}

function searchTasks() {
    const search = document.getElementById('searchInput').value;
    const params = new URLSearchParams(window.location.search);
    if(search) {
        params.set('search', search);
    } else {
        params.delete('search');
    }
    params.set('view', 'tasks');
    window.location.href = `?${params.toString()}`;
}

// Task management functions
function editTask(taskId) {
    // Fetch task data via AJAX
    fetch(`?ajax=get_task&id=${taskId}`)
        .then(response => response.json())
        .then(task => {
            if (task && task.id) {
                document.getElementById('formAction').value = 'update_task';
                document.getElementById('taskId').value = taskId;
                document.getElementById('modalTitle').textContent = 'Edit Task';
                document.getElementById('submitBtn').innerHTML = '<i class="fas fa-save"></i> Update Task';
                document.getElementById('statusField').style.display = 'block';
                
                // Populate form fields
                document.getElementById('taskTitle').value = task.title || '';
                document.getElementById('taskDescription').value = task.description || '';
                document.getElementById('taskDueDate').value = task.due_date || '';
                document.getElementById('taskPriority').value = task.priority || 'medium';
                document.getElementById('taskCategory').value = task.category_id || '';
                document.getElementById('taskStatus').value = task.status || 'todo';
                
                // Show the modal
                new bootstrap.Modal(document.getElementById('taskModal')).show();
            } else {
                alert('Task not found or access denied');
            }
        })
        .catch(error => {
            console.error('Error fetching task:', error);
            alert('Error loading task data');
        });
}

function deleteTask(taskId) {
    if(confirm('Are you sure you want to delete this task?')) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.innerHTML = `
            <input type="hidden" name="action" value="delete_task">
            <input type="hidden" name="task_id" value="${taskId}">
        `;
        document.body.appendChild(form);
        form.submit();
    }
}

function markComplete(taskId) {
    const form = document.createElement('form');
    form.method = 'POST';
    form.innerHTML = `
        <input type="hidden" name="action" value="update_task">
        <input type="hidden" name="task_id" value="${taskId}">
        <input type="hidden" name="status" value="completed">
    `;
    document.body.appendChild(form);
    form.submit();
}

function viewComments(taskId) {
    document.getElementById('commentTaskId').value = taskId;
    
    // Show loading spinner
    document.getElementById('commentsList').innerHTML = `
        <div class="text-center">
            <div class="spinner-border" role="status">
                <span class="visually-hidden">Loading...</span>
            </div>
        </div>
    `;
    
    // Fetch comments via AJAX
    fetch(`?ajax=get_comments&task_id=${taskId}`)
        .then(response => response.json())
        .then(comments => {
            let commentsHtml = '';
            if (comments.length === 0) {
                commentsHtml = '<p class="text-muted text-center">No comments yet</p>';
            } else {
                comments.forEach(comment => {
                    const commentDate = new Date(comment.created_at).toLocaleString();
                    commentsHtml += `
                        <div class="mb-3 p-3 bg-light rounded">
                            <div class="d-flex justify-content-between mb-2">
                                <strong>${comment.username}</strong>
                                <small class="text-muted">${commentDate}</small>
                            </div>
                            <p class="mb-0">${comment.comment}</p>
                        </div>
                    `;
                });
            }
            document.getElementById('commentsList').innerHTML = commentsHtml;
        })
        .catch(error => {
            console.error('Error fetching comments:', error);
            document.getElementById('commentsList').innerHTML = '<p class="text-danger">Error loading comments</p>';
        });
    
    // Show the modal
    new bootstrap.Modal(document.getElementById('commentsModal')).show();
}

// Modal management
document.addEventListener('DOMContentLoaded', function() {
    const taskModal = document.getElementById('taskModal');
    if (taskModal) {
        taskModal.addEventListener('hidden.bs.modal', function() {
            document.getElementById('taskForm').reset();
            document.getElementById('formAction').value = 'create_task';
            document.getElementById('taskId').value = '';
            document.getElementById('modalTitle').textContent = 'Add New Task';
            document.getElementById('submitBtn').innerHTML = '<i class="fas fa-save"></i> Save Task';
            document.getElementById('statusField').style.display = 'none';
        });
    }
    
    // Kanban functionality
    if(document.querySelector('.kanban-column')) {
        initKanban();
    }
    
    // Auto-dismiss alerts
    setTimeout(() => {
        const alerts = document.querySelectorAll('.alert:not(.alert-persistent)');
        alerts.forEach(alert => {
            const alertInstance = bootstrap.Alert.getInstance(alert);
            if (alertInstance) {
                alertInstance.close();
            }
        });
    }, 5000);
    
    // Search functionality
    const searchInput = document.getElementById('searchInput');
    if (searchInput) {
        searchInput.addEventListener('keypress', function(e) {
            if(e.key === 'Enter') {
                searchTasks();
            }
        });
    }
});

// Kanban drag and drop functionality
function initKanban() {
    const columns = document.querySelectorAll('.kanban-column');
    
    columns.forEach(column => {
        column.addEventListener('dragover', handleDragOver);
        column.addEventListener('drop', handleDrop);
        column.addEventListener('dragenter', handleDragEnter);
        column.addEventListener('dragleave', handleDragLeave);
    });
    
    const cards = document.querySelectorAll('[draggable="true"]');
    cards.forEach(card => {
        card.addEventListener('dragstart', handleDragStart);
        card.addEventListener('dragend', handleDragEnd);
    });
}

let draggedTaskId = null;

function handleDragStart(e) {
    draggedTaskId = e.target.dataset.taskId;
    e.target.style.opacity = '0.5';
    e.dataTransfer.effectAllowed = 'move';
}

function handleDragEnd(e) {
    e.target.style.opacity = '1';
    // Remove any drag indicators
    document.querySelectorAll('.kanban-column').forEach(col => {
        col.classList.remove('drag-over');
    });
}

function handleDragEnter(e) {
    e.preventDefault();
    e.target.closest('.kanban-column').classList.add('drag-over');
}

function handleDragLeave(e) {
    e.preventDefault();
    if (!e.target.closest('.kanban-column').contains(e.relatedTarget)) {
        e.target.closest('.kanban-column').classList.remove('drag-over');
    }
}

function handleDragOver(e) {
    e.preventDefault();
    e.dataTransfer.dropEffect = 'move';
}

function handleDrop(e) {
    e.preventDefault();
    const column = e.target.closest('.kanban-column');
    if (!column || !draggedTaskId) return;
    
    const status = column.dataset.status;
    if (status) {
        updateTaskStatus(draggedTaskId, status);
    }
    
    column.classList.remove('drag-over');
    draggedTaskId = null;
}

function updateTaskStatus(taskId, status) {
    // Show loading indicator on the card
    const card = document.querySelector(`[data-task-id="${taskId}"]`);
    if (card) {
        card.style.opacity = '0.6';
        const originalContent = card.innerHTML;
        card.innerHTML += '<div class="text-center mt-2"><i class="fas fa-spinner fa-spin"></i> Updating...</div>';
        
        // Revert if there's an error
        setTimeout(() => {
            card.style.opacity = '1';
            card.innerHTML = originalContent;
        }, 1000);
    }
    
    // Create a form to submit the status update
    const form = document.createElement('form');
    form.method = 'POST';
    form.innerHTML = `
        <input type="hidden" name="action" value="update_task">
        <input type="hidden" name="task_id" value="${taskId}">
        <input type="hidden" name="status" value="${status}">
    `;
    
    document.body.appendChild(form);
    form.submit();
}

// Form validation
const taskForm = document.getElementById('taskForm');
if (taskForm) {
    taskForm.addEventListener('submit', function(e) {
        const title = document.getElementById('taskTitle').value.trim();
        if (!title) {
            e.preventDefault();
            alert('Task title is required');
            document.getElementById('taskTitle').focus();
            return;
        }
        
        const fileInput = document.querySelector('input[name="task_image"]');
        if (fileInput && fileInput.files.length > 0) {
            const file = fileInput.files[0];
            const maxSize = 5 * 1024 * 1024; // 5MB
            const allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
            
            if (file.size > maxSize) {
                e.preventDefault();
                alert('Image file is too large. Maximum size is 5MB.');
                return;
            }
            
            if (!allowedTypes.includes(file.type)) {
                e.preventDefault();
                alert('Invalid file type. Only JPG, PNG, GIF, and WebP files are allowed.');
                return;
            }
        }
        
        // Show loading state
        const submitBtn = document.getElementById('submitBtn');
        const originalText = submitBtn.innerHTML;
        submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Saving...';
        submitBtn.disabled = true;
        
        // Reset button after some time (in case of slow response)
        setTimeout(() => {
            submitBtn.innerHTML = originalText;
            submitBtn.disabled = false;
        }, 5000);
    });
}

// Comment form validation
const commentForm = document.getElementById('commentForm');
if (commentForm) {
    commentForm.addEventListener('submit', function(e) {
        const comment = this.querySelector('textarea[name="comment"]').value.trim();
        if (!comment) {
            e.preventDefault();
            alert('Please enter a comment');
            return;
        }
        
        // Show loading state
        const submitBtn = this.querySelector('button[type="submit"]');
        const originalText = submitBtn.innerHTML;
        submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Adding...';
        submitBtn.disabled = true;
        
        // Reset button after some time
        setTimeout(() => {
            submitBtn.innerHTML = originalText;
            submitBtn.disabled = false;
        }, 3000);
    });
}

// Enhanced task card interactions
document.addEventListener('click', function(e) {
    if (e.target.closest('.task-card') && e.detail === 2) {
        const taskCard = e.target.closest('.task-card');
        const taskId = taskCard.dataset.taskId;
        
        if (taskId) {
            editTask(taskId);
        }
    }
});

// Keyboard shortcuts
document.addEventListener('keydown', function(e) {
    // Ctrl/Cmd + N to add new task
    if ((e.ctrlKey || e.metaKey) && e.key === 'n') {
        e.preventDefault();
        const addTaskBtn = document.querySelector('[data-bs-target="#taskModal"]');
        if (addTaskBtn) {
            addTaskBtn.click();
        }
    }
    
    // Escape to close modals
    if (e.key === 'Escape') {
        const openModals = document.querySelectorAll('.modal.show');
        openModals.forEach(modal => {
            const bsModal = bootstrap.Modal.getInstance(modal);
            if (bsModal) {
                bsModal.hide();
            }
        });
    }
    
    // Ctrl/Cmd + F to focus search
    if ((e.ctrlKey || e.metaKey) && e.key === 'f') {
        const searchInput = document.getElementById('searchInput');
        if (searchInput) {
            e.preventDefault();
            searchInput.focus();
        }
    }
});

// Responsive behavior
function handleResponsiveLayout() {
    const sidebar = document.querySelector('.sidebar');
    const mainContent = document.querySelector('.main-content');
    
    if (window.innerWidth < 768) {
        if (sidebar && !sidebar.classList.contains('mobile-hidden')) {
            sidebar.classList.add('mobile-hidden');
            sidebar.style.display = 'none';
        }
        if (mainContent) {
            mainContent.classList.remove('col-md-9');
            mainContent.classList.add('col-12');
        }
    } else {
        if (sidebar && sidebar.classList.contains('mobile-hidden')) {
            sidebar.classList.remove('mobile-hidden');
            sidebar.style.display = 'block';
        }
        if (mainContent) {
            mainContent.classList.remove('col-12');
            mainContent.classList.add('col-md-9');
        }
    }
}

window.addEventListener('resize', handleResponsiveLayout);
document.addEventListener('DOMContentLoaded', handleResponsiveLayout);

// Progress tracking and animations
function updateProgressBars() {
    const progressBars = document.querySelectorAll('.progress-bar');
    progressBars.forEach(bar => {
        const width = bar.style.width;
        bar.style.width = '0%';
        setTimeout(() => {
            bar.style.width = width;
            bar.style.transition = 'width 1s ease-in-out';
        }, 100);
    });
}

// Initialize progress bars animation
document.addEventListener('DOMContentLoaded', function() {
    updateProgressBars();
});

// Utility functions
function formatDate(dateString) {
    const date = new Date(dateString);
    return date.toLocaleDateString('en-US', { 
        year: 'numeric', 
        month: 'short', 
        day: 'numeric' 
    });
}

function showNotification(message, type = 'info') {
    const alertDiv = document.createElement('div');
    alertDiv.className = `alert alert-${type} alert-dismissible fade show`;
    alertDiv.innerHTML = `
        ${message}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    `;
    
    const container = document.querySelector('.main-content') || document.body;
    container.insertBefore(alertDiv, container.firstChild);
    
    // Auto-dismiss after 5 seconds
    setTimeout(() => {
        const alertInstance = bootstrap.Alert.getInstance(alertDiv);
        if (alertInstance) {
            alertInstance.close();
        }
    }, 5000);
}

// Enhanced drag and drop visual feedback
document.addEventListener('DOMContentLoaded', function() {
    const style = document.createElement('style');
    style.textContent = `
        .kanban-column.drag-over {
            background: rgba(0, 123, 255, 0.1);
            border: 2px dashed #007bff;
        }
        
        .task-card[draggable="true"]:hover {
            cursor: move;
        }
        
        .task-card.dragging {
            transform: rotate(5deg);
            z-index: 1000;
        }
        
        @media (max-width: 768px) {
            .kanban-column {
                margin-bottom: 20px;
            }
        }
    `;
    document.head.appendChild(style);
});

// Print functionality
function printTasks() {
    const printContent = document.querySelector('.main-content').innerHTML;
    const printWindow = window.open('', '_blank');
    printWindow.document.write(`
        <html>
            <head>
                <title>TaskMaster - Tasks</title>
                <link href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.0/css/bootstrap.min.css" rel="stylesheet">
                <style>
                    body { font-family: Arial, sans-serif; }
                    .task-card { page-break-inside: avoid; margin-bottom: 15px; border: 1px solid #ddd; }
                    @media print { 
                        .btn, .dropdown, .modal { display: none !important; }
                        .sidebar { display: none !important; }
                    }
                </style>
            </head>
            <body>
                <div class="container-fluid">
                    <h1>TaskMaster - My Tasks</h1>
                    <p>Generated on: ${new Date().toLocaleString()}</p>
                    ${printContent}
                </div>
            </body>
        </html>
    `);
    printWindow.document.close();
    printWindow.print();
}

// Export functionality (CSV export)
function exportTasksToCSV() {
    const tasks = [];
    document.querySelectorAll('.task-card').forEach(card => {
        const title = card.querySelector('h5, h6')?.textContent?.trim() || '';
        const description = card.querySelector('.text-muted')?.textContent?.trim() || '';
        const badges = card.querySelectorAll('.badge');
        const priority = badges[0]?.textContent?.trim() || '';
        const status = badges[1]?.textContent?.trim() || '';
        const dateElement = card.querySelector('small');
        const dueDate = dateElement ? dateElement.textContent.replace('📅', '').trim() : '';
        
        if (title) {
            tasks.push({
                title: title.replace(/"/g, '""'),
                description: description.replace(/"/g, '""'),
                priority: priority,
                status: status,
                dueDate: dueDate
            });
        }
    });
    
    if (tasks.length === 0) {
        alert('No tasks to export');
        return;
    }
    
    let csvContent = "Title,Description,Priority,Status,Due Date\n";
    tasks.forEach(task => {
        csvContent += `"${task.title}","${task.description}","${task.priority}","${task.status}","${task.dueDate}"\n`;
    });
    
    const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
    const url = window.URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `taskmaster_tasks_${new Date().toISOString().split('T')[0]}.csv`;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    window.URL.revokeObjectURL(url);
}

// Enhanced error handling for AJAX requests
function handleAjaxError(error, context = 'operation') {
    console.error(`Error during ${context}:`, error);
    showNotification(`An error occurred during ${context}. Please try again.`, 'danger');
}

// Improved task loading with error handling
function editTask(taskId) {
    fetch(`?ajax=get_task&id=${taskId}`)
        .then(response => {
            if (!response.ok) {
                throw new Error('Network response was not ok');
            }
            return response.json();
        })
        .then(task => {
            if (task && task.id) {
                document.getElementById('formAction').value = 'update_task';
                document.getElementById('taskId').value = taskId;
                document.getElementById('modalTitle').textContent = 'Edit Task';
                document.getElementById('submitBtn').innerHTML = '<i class="fas fa-save"></i> Update Task';
                document.getElementById('statusField').style.display = 'block';
                
                // Populate form fields with fallbacks
                document.getElementById('taskTitle').value = task.title || '';
                document.getElementById('taskDescription').value = task.description || '';
                document.getElementById('taskDueDate').value = task.due_date || '';
                document.getElementById('taskPriority').value = task.priority || 'medium';
                document.getElementById('taskCategory').value = task.category_id || '';
                document.getElementById('taskStatus').value = task.status || 'todo';
                
                // Show the modal
                new bootstrap.Modal(document.getElementById('taskModal')).show();
            } else {
                throw new Error('Task not found or access denied');
            }
        })
        .catch(error => {
            handleAjaxError(error, 'task loading');
        });
}

// Service Worker registration for basic offline support
if ('serviceWorker' in navigator) {
    window.addEventListener('load', function() {
        // Only register if sw.js exists
        fetch('/sw.js').then(() => {
            navigator.serviceWorker.register('/sw.js').then(function(registration) {
                console.log('SW registered: ', registration);
            }).catch(function(registrationError) {
                console.log('SW registration failed: ', registrationError);
            });
        }).catch(() => {
            // sw.js doesn't exist, skip registration
            console.log('Service worker not available');
        });
    });
}

// Initialize tooltips if Bootstrap is fully loaded
document.addEventListener('DOMContentLoaded', function() {
    if (typeof bootstrap !== 'undefined' && bootstrap.Tooltip) {
        const tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
        tooltipTriggerList.map(function (tooltipTriggerEl) {
            return new bootstrap.Tooltip(tooltipTriggerEl);
        });
    }
});
</script>

</body>
</html>