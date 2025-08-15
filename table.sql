-- TaskMaster Database Setup SQL
-- This file creates the complete database structure for the TaskMaster application
-- Run this file to set up your database from scratch

-- Create Database
CREATE DATABASE IF NOT EXISTS taskmaster_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE taskmaster_db;

-- Drop existing tables if they exist (in correct order due to foreign key constraints)
DROP TABLE IF EXISTS task_comments;
DROP TABLE IF EXISTS tasks;
DROP TABLE IF EXISTS categories;
DROP TABLE IF EXISTS users;

-- Create Users Table
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) UNIQUE NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    INDEX idx_email (email),
    INDEX idx_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Create Categories Table
CREATE TABLE categories (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    name VARCHAR(100) NOT NULL,
    color VARCHAR(7) DEFAULT '#007bff',
    description TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user_id (user_id),
    INDEX idx_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Create Tasks Table
CREATE TABLE tasks (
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
    FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL,
    INDEX idx_user_id (user_id),
    INDEX idx_category_id (category_id),
    INDEX idx_status (status),
    INDEX idx_priority (priority),
    INDEX idx_due_date (due_date),
    INDEX idx_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Create Task Comments Table
CREATE TABLE task_comments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    task_id INT NOT NULL,
    user_id INT NOT NULL,
    comment TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_task_id (task_id),
    INDEX idx_user_id (user_id),
    INDEX idx_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Optional: Create additional useful tables for future features

-- User Sessions Table (for better session management)
CREATE TABLE user_sessions (
    id VARCHAR(128) PRIMARY KEY,
    user_id INT NOT NULL,
    ip_address VARCHAR(45),
    user_agent TEXT,
    last_activity TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user_id (user_id),
    INDEX idx_last_activity (last_activity)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Task Attachments Table (for multiple file attachments per task)
CREATE TABLE task_attachments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    task_id INT NOT NULL,
    filename VARCHAR(255) NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    file_path VARCHAR(500) NOT NULL,
    file_size INT NOT NULL,
    mime_type VARCHAR(100) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE CASCADE,
    INDEX idx_task_id (task_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Activity Log Table (for tracking user actions)
CREATE TABLE activity_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    action VARCHAR(50) NOT NULL,
    entity_type VARCHAR(50) NOT NULL,
    entity_id INT NOT NULL,
    details JSON,
    ip_address VARCHAR(45),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user_id (user_id),
    INDEX idx_action (action),
    INDEX idx_entity (entity_type, entity_id),
    INDEX idx_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Sample Data Insert
-- Insert sample users (passwords are hashed for 'password123')
INSERT INTO users (username, email, password) VALUES 
('demo_user', 'demo@taskmaster.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'),
('john_doe', 'john@example.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'),
('jane_smith', 'jane@example.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi');

-- Insert sample categories for demo_user (ID = 1)
INSERT INTO categories (user_id, name, color, description) VALUES 
(1, 'Personal', '#28a745', 'Personal tasks and activities'),
(1, 'Work', '#007bff', 'Work-related tasks and projects'),
(1, 'Shopping', '#ffc107', 'Shopping lists and purchases'),
(1, 'Health', '#dc3545', 'Health and fitness related tasks'),
(1, 'Learning', '#6f42c1', 'Educational and learning tasks'),
(1, 'Home', '#fd7e14', 'Home maintenance and improvement');

-- Insert sample categories for john_doe (ID = 2)
INSERT INTO categories (user_id, name, color, description) VALUES 
(2, 'Personal', '#28a745', 'Personal tasks and activities'),
(2, 'Work', '#007bff', 'Work-related tasks and projects'),
(2, 'Shopping', '#ffc107', 'Shopping lists and purchases'),
(2, 'Health', '#dc3545', 'Health and fitness related tasks');

-- Insert sample tasks
INSERT INTO tasks (user_id, category_id, title, description, due_date, priority, status) VALUES 
-- Tasks for demo_user
(1, 1, 'Plan weekend trip', 'Research and plan a weekend getaway with family', '2025-08-15', 'medium', 'todo'),
(1, 2, 'Complete project proposal', 'Finish the Q3 project proposal document and submit for review', '2025-08-12', 'high', 'in_progress'),
(1, 3, 'Buy groceries', 'Weekly grocery shopping\n- Milk\n- Bread\n- Fruits\n- Vegetables', '2025-08-10', 'medium', 'todo'),
(1, 4, 'Doctor appointment', 'Annual health checkup with Dr. Smith', '2025-08-14', 'high', 'todo'),
(1, 5, 'Learn JavaScript', 'Complete the online JavaScript course on Udemy', '2025-08-20', 'low', 'in_progress'),
(1, 6, 'Fix kitchen faucet', 'The kitchen faucet is leaking and needs repair', '2025-08-11', 'medium', 'todo'),
(1, 2, 'Team meeting preparation', 'Prepare presentation slides for the weekly team meeting', '2025-08-09', 'high', 'completed'),
(1, 1, 'Call mom', 'Weekly call with mom to catch up', NULL, 'low', 'completed'),

-- Tasks for john_doe
(2, 6, 'Update resume', 'Update resume with latest job experience and skills', '2025-08-13', 'medium', 'todo'),
(2, 7, 'Client presentation', 'Prepare and deliver presentation to new client', '2025-08-11', 'high', 'in_progress'),
(2, 8, 'Buy birthday gift', 'Find and buy birthday gift for sister', '2025-08-16', 'medium', 'todo'),
(2, 9, 'Gym workout', 'Complete chest and triceps workout routine', NULL, 'low', 'completed');

-- Insert sample comments
INSERT INTO task_comments (task_id, user_id, comment) VALUES 
(2, 1, 'Started working on the executive summary section'),
(2, 1, 'Need to gather more data for the financial projections'),
(5, 1, 'Completed the basics module, moving on to DOM manipulation'),
(10, 2, 'Found a few good options online, need to decide between them'),
(10, 2, 'Decided to go with the presentation for the marketing team');

-- Insert sample activity logs
INSERT INTO activity_logs (user_id, action, entity_type, entity_id, details, ip_address) VALUES 
(1, 'CREATE', 'task', 1, JSON_OBJECT('title', 'Plan weekend trip', 'priority', 'medium'), '127.0.0.1'),
(1, 'UPDATE', 'task', 2, JSON_OBJECT('status', 'in_progress', 'previous_status', 'todo'), '127.0.0.1'),
(1, 'COMPLETE', 'task', 7, JSON_OBJECT('completed_at', '2025-08-08 14:30:00'), '127.0.0.1'),
(2, 'CREATE', 'task', 9, JSON_OBJECT('title', 'Update resume', 'category', 'Personal'), '192.168.1.100');

-- Create useful views for reporting and analytics

-- View for task statistics by user
CREATE VIEW user_task_stats AS
SELECT 
    u.id as user_id,
    u.username,
    COUNT(t.id) as total_tasks,
    SUM(CASE WHEN t.status = 'completed' THEN 1 ELSE 0 END) as completed_tasks,
    SUM(CASE WHEN t.status = 'todo' THEN 1 ELSE 0 END) as todo_tasks,
    SUM(CASE WHEN t.status = 'in_progress' THEN 1 ELSE 0 END) as in_progress_tasks,
    SUM(CASE WHEN t.due_date < CURDATE() AND t.status != 'completed' THEN 1 ELSE 0 END) as overdue_tasks,
    ROUND(
        (SUM(CASE WHEN t.status = 'completed' THEN 1 ELSE 0 END) * 100.0) / 
        NULLIF(COUNT(t.id), 0), 2
    ) as completion_percentage
FROM users u
LEFT JOIN tasks t ON u.id = t.user_id
GROUP BY u.id, u.username;

-- View for task details with category information
CREATE VIEW task_details AS
SELECT 
    t.id,
    t.user_id,
    u.username,
    t.title,
    t.description,
    t.due_date,
    t.priority,
    t.status,
    t.created_at,
    t.updated_at,
    t.completed_at,
    c.name as category_name,
    c.color as category_color,
    CASE 
        WHEN t.due_date < CURDATE() AND t.status != 'completed' THEN 'overdue'
        WHEN t.due_date = CURDATE() AND t.status != 'completed' THEN 'due_today'
        ELSE 'normal'
    END as urgency_status
FROM tasks t
JOIN users u ON t.user_id = u.id
LEFT JOIN categories c ON t.category_id = c.id;

-- Create stored procedures for common operations

DELIMITER //

-- Procedure to create a new task with automatic category assignment
CREATE PROCEDURE CreateTaskWithCategory(
    IN p_user_id INT,
    IN p_title VARCHAR(255),
    IN p_description TEXT,
    IN p_due_date DATE,
    IN p_priority ENUM('low', 'medium', 'high'),
    IN p_category_name VARCHAR(100),
    OUT p_task_id INT
)
BEGIN
    DECLARE v_category_id INT DEFAULT NULL;
    
    -- Find or create category
    IF p_category_name IS NOT NULL AND p_category_name != '' THEN
        SELECT id INTO v_category_id 
        FROM categories 
        WHERE user_id = p_user_id AND name = p_category_name 
        LIMIT 1;
        
        -- Create category if it doesn't exist
        IF v_category_id IS NULL THEN
            INSERT INTO categories (user_id, name) 
            VALUES (p_user_id, p_category_name);
            SET v_category_id = LAST_INSERT_ID();
        END IF;
    END IF;
    
    -- Create the task
    INSERT INTO tasks (user_id, category_id, title, description, due_date, priority)
    VALUES (p_user_id, v_category_id, p_title, p_description, p_due_date, p_priority);
    
    SET p_task_id = LAST_INSERT_ID();
    
    -- Log the activity
    INSERT INTO activity_logs (user_id, action, entity_type, entity_id, details)
    VALUES (p_user_id, 'CREATE', 'task', p_task_id, 
            JSON_OBJECT('title', p_title, 'priority', p_priority, 'category', p_category_name));
END//

-- Procedure to mark task as completed
CREATE PROCEDURE CompleteTask(
    IN p_task_id INT,
    IN p_user_id INT
)
BEGIN
    DECLARE v_task_exists INT DEFAULT 0;
    
    -- Check if task exists and belongs to user
    SELECT COUNT(*) INTO v_task_exists 
    FROM tasks 
    WHERE id = p_task_id AND user_id = p_user_id AND status != 'completed';
    
    IF v_task_exists > 0 THEN
        UPDATE tasks 
        SET status = 'completed', 
            completed_at = NOW(),
            updated_at = NOW()
        WHERE id = p_task_id AND user_id = p_user_id;
        
        -- Log the activity
        INSERT INTO activity_logs (user_id, action, entity_type, entity_id, details)
        VALUES (p_user_id, 'COMPLETE', 'task', p_task_id, 
                JSON_OBJECT('completed_at', NOW()));
    END IF;
END//

-- Function to calculate user's productivity score
CREATE FUNCTION GetProductivityScore(p_user_id INT) 
RETURNS DECIMAL(5,2)
READS SQL DATA
DETERMINISTIC
BEGIN
    DECLARE v_total_tasks INT DEFAULT 0;
    DECLARE v_completed_tasks INT DEFAULT 0;
    DECLARE v_overdue_tasks INT DEFAULT 0;
    DECLARE v_score DECIMAL(5,2) DEFAULT 0.00;
    
    -- Get task counts
    SELECT 
        COUNT(*),
        SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END),
        SUM(CASE WHEN due_date < CURDATE() AND status != 'completed' THEN 1 ELSE 0 END)
    INTO v_total_tasks, v_completed_tasks, v_overdue_tasks
    FROM tasks 
    WHERE user_id = p_user_id;
    
    -- Calculate productivity score (0-100)
    IF v_total_tasks > 0 THEN
        SET v_score = (v_completed_tasks * 100.0 / v_total_tasks) - (v_overdue_tasks * 5.0);
        IF v_score < 0 THEN SET v_score = 0; END IF;
        IF v_score > 100 THEN SET v_score = 100; END IF;
    END IF;
    
    RETURN v_score;
END//

DELIMITER ;

-- Create triggers for automatic updates

-- Trigger to automatically update task updated_at when status changes
DELIMITER //
CREATE TRIGGER tasks_status_update 
    BEFORE UPDATE ON tasks
    FOR EACH ROW
BEGIN
    IF OLD.status != NEW.status THEN
        SET NEW.updated_at = NOW();
        
        IF NEW.status = 'completed' AND OLD.status != 'completed' THEN
            SET NEW.completed_at = NOW();
        ELSEIF NEW.status != 'completed' THEN
            SET NEW.completed_at = NULL;
        END IF;
    END IF;
END//

-- Trigger to log task updates
CREATE TRIGGER tasks_update_log 
    AFTER UPDATE ON tasks
    FOR EACH ROW
BEGIN
    IF OLD.status != NEW.status THEN
        INSERT INTO activity_logs (user_id, action, entity_type, entity_id, details)
        VALUES (NEW.user_id, 'UPDATE', 'task', NEW.id, 
                JSON_OBJECT('status', NEW.status, 'previous_status', OLD.status));
    END IF;
END//

-- Trigger to clean up task attachments when task is deleted
CREATE TRIGGER tasks_cleanup 
    AFTER DELETE ON tasks
    FOR EACH ROW
BEGIN
    DELETE FROM task_attachments WHERE task_id = OLD.id;
    
    INSERT INTO activity_logs (user_id, action, entity_type, entity_id, details)
    VALUES (OLD.user_id, 'DELETE', 'task', OLD.id, 
            JSON_OBJECT('title', OLD.title, 'deleted_at', NOW()));
END//

DELIMITER ;

-- Insert some performance indexes for better query performance
CREATE INDEX idx_tasks_user_status ON tasks(user_id, status);
CREATE INDEX idx_tasks_user_due_date ON tasks(user_id, due_date);
CREATE INDEX idx_tasks_user_priority ON tasks(user_id, priority);
CREATE INDEX idx_tasks_status_due_date ON tasks(status, due_date);

-- Final verification queries to check the setup
SELECT 'Database setup completed successfully!' as message;

-- Show table information
SELECT 
    TABLE_NAME as 'Table',
    TABLE_ROWS as 'Rows',
    ROUND(((DATA_LENGTH + INDEX_LENGTH) / 1024 / 1024), 2) as 'Size (MB)'
FROM information_schema.TABLES 
WHERE TABLE_SCHEMA = 'taskmaster_db'
ORDER BY TABLE_NAME;

-- Show sample data count
SELECT 
    (SELECT COUNT(*) FROM users) as total_users,
    (SELECT COUNT(*) FROM categories) as total_categories,
    (SELECT COUNT(*) FROM tasks) as total_tasks,
    (SELECT COUNT(*) FROM task_comments) as total_comments;