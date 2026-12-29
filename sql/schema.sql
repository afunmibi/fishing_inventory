-- FishCool Co. Inventory System
-- Database Schema

CREATE DATABASE IF NOT EXISTS fishcool;
USE fishcool;

-- Users (Authentication)
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    full_name VARCHAR(100) NOT NULL,
    role ENUM('admin', 'staff') DEFAULT 'staff',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Categories (Fish groupings)
CREATE TABLE IF NOT EXISTS categories (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    description TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Products (Fish varieties)
CREATE TABLE IF NOT EXISTS products (
    id INT AUTO_INCREMENT PRIMARY KEY,
    category_id INT NOT NULL,
    name VARCHAR(150) NOT NULL,
    description TEXT,
    cost_price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    selling_price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    stock_quantity DECIMAL(10,2) NOT NULL DEFAULT 0,
    unit VARCHAR(20) DEFAULT 'kg',
    reorder_level DECIMAL(10,2) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE CASCADE
);

-- Customers
CREATE TABLE IF NOT EXISTS customers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    phone VARCHAR(20),
    email VARCHAR(100),
    address TEXT,
    balance DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Suppliers
CREATE TABLE IF NOT EXISTS suppliers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    phone VARCHAR(20),
    email VARCHAR(100),
    address TEXT,
    balance DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Stock Transactions (In/Out movements)
CREATE TABLE IF NOT EXISTS stock_transactions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    product_id INT NOT NULL,
    type ENUM('in', 'out') NOT NULL,
    quantity DECIMAL(10,2) NOT NULL,
    unit_price DECIMAL(10,2) NOT NULL,
    total_amount DECIMAL(10,2) NOT NULL,
    party_type ENUM('supplier', 'customer', 'none') DEFAULT 'none',
    party_id INT DEFAULT NULL,
    reference VARCHAR(100),
    notes TEXT,
    transaction_date DATE NOT NULL,
    created_by INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    FOREIGN KEY (created_by) REFERENCES users(id)
);

-- Financial Transactions (Ledger - Credit/Debit)
CREATE TABLE IF NOT EXISTS financial_transactions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    type ENUM('credit', 'debit') NOT NULL,
    category ENUM('sale', 'purchase', 'payment_received', 'payment_made', 'expense', 'adjustment') NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    description TEXT,
    party_type ENUM('customer', 'supplier', 'other') DEFAULT 'other',
    party_id INT DEFAULT NULL,
    reference VARCHAR(100),
    payment_status ENUM('paid', 'unpaid') DEFAULT 'unpaid',
    technical_notes TEXT,
    transaction_date DATE NOT NULL,
    created_by INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (created_by) REFERENCES users(id)
);

-- Sample Data
INSERT INTO users (username, password, full_name, role) VALUES
('admin', '$2y$10$enP5m2lSaBPxxszie7taoe0E7hgNBcgRSuS7s24ZJyxP/7KRrvaNW', 'Admin User', 'admin'),
('staff', '$2y$10$enP5m2lSaBPxxszie7taoe0E7hgNBcgRSuS7s24ZJyxP/7KRrvaNW', 'Staff User', 'staff');
-- Default password for both: password

INSERT INTO categories (name, description) VALUES
('Freshwater Fish', 'Fish sourced from rivers and lakes'),
('Saltwater Fish', 'Fish sourced from oceans and seas'),
('Smoked Fish', 'Fish processed with smoking methods'),
('Salted Fish', 'Fish preserved with salt'),
('Shellfish', 'Shellfish and crustaceans');

INSERT INTO products (category_id, name, description, cost_price, selling_price, stock_quantity, unit, reorder_level) VALUES
(1, 'Tilapia', 'Freshwater tilapia, whole', 1000.00, 1200.00, 50.00, 'kg', 10.00),
(1, 'Catfish', 'Fresh catfish, cleaned', 1250.00, 1500.00, 30.00, 'kg', 8.00),
(2, 'Mackerel', 'Atlantic mackerel', 1500.00, 1800.00, 40.00, 'kg', 10.00),
(2, 'Tuna', 'Yellowfin tuna steaks', 3000.00, 3500.00, 20.00, 'kg', 5.00),
(3, 'Smoked Mackerel', 'Hot smoked mackerel', 2100.00, 2500.00, 15.00, 'kg', 5.00),
(3, 'Smoked Catfish', 'Smoked catfish fillets', 2400.00, 2800.00, 12.00, 'kg', 4.00),
(4, 'Dried Tilapia', 'Salted and sun-dried tilapia', 750.00, 900.00, 25.00, 'kg', 8.00),
(5, 'Prawns', 'Fresh jumbo prawns', 3800.00, 4500.00, 10.00, 'kg', 3.00);
