-- YBT PROCUREMENT Database Structure
CREATE DATABASE IF NOT EXISTS ybt_procurement;
USE ybt_procurement;

-- Settings table
CREATE TABLE settings (
    id INT PRIMARY KEY AUTO_INCREMENT,
    exchange_rate DECIMAL(10,4) DEFAULT 1200.00,
    procurement_rate DECIMAL(5,2) DEFAULT 5.00,
    company_address TEXT,
    company_logo VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Insert default settings
INSERT INTO settings (exchange_rate, procurement_rate, company_address) 
VALUES (1200.00, 5.00, 'YBT PROCUREMENT\nLagos, Nigeria\nPhone: +234-XXX-XXXX-XXX');

-- Clients table
CREATE TABLE clients (
    id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(255) NOT NULL,
    email VARCHAR(255),
    phone VARCHAR(50),
    address TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Invoices table
CREATE TABLE invoices (
    id INT PRIMARY KEY AUTO_INCREMENT,
    invoice_number VARCHAR(50) UNIQUE NOT NULL,
    client_id INT,
    total_goods DECIMAL(12,2) DEFAULT 0,
    total_procurement_fee DECIMAL(12,2) DEFAULT 0,
    total_express_fee DECIMAL(12,2) DEFAULT 0,
    total_yuan DECIMAL(12,2) DEFAULT 0,
    total_naira DECIMAL(12,2) DEFAULT 0,
    exchange_rate DECIMAL(10,4),
    status ENUM('draft', 'sent', 'paid') DEFAULT 'draft',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (client_id) REFERENCES clients(id)
);

-- Invoice items table
CREATE TABLE invoice_items (
    id INT PRIMARY KEY AUTO_INCREMENT,
    invoice_id INT,
    product_image VARCHAR(255),
    quantity INT NOT NULL,
    express_fee DECIMAL(10,2) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE
);

-- Product specifications table (for multiple descriptions per item)
CREATE TABLE product_specifications (
    id INT PRIMARY KEY AUTO_INCREMENT,
    item_id INT,
    description TEXT NOT NULL,
    price DECIMAL(10,2) NOT NULL,
    quantity INT NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (item_id) REFERENCES invoice_items(id) ON DELETE CASCADE
);
