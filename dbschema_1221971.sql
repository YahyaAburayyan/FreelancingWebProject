
-- Users Table 
CREATE TABLE users (
    user_id VARCHAR(10) PRIMARY KEY,
    first_name VARCHAR(50) NOT NULL,
    last_name  VARCHAR(50) NOT NULL,
    email VARCHAR(100) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    phone VARCHAR(10)  NOT NULL,
    country VARCHAR(50)  NOT NULL,
    city VARCHAR(50)  NOT NULL,
    role ENUM('Client', 'Freelancer') NOT NULL,
    status ENUM('Active', 'Inactive') NOT NULL DEFAULT 'Active',
    profile_photo VARCHAR(255),
    rating DECIMAL(3,2) DEFAULT 0.00,
    registration_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    -- UC3 Professional Profile Fields (Freelancers only)
    -- These fields are nullable and only used when role='Freelancer'
    professional_title VARCHAR(100) NULL,
    bio TEXT NULL,
    skills VARCHAR(200) NULL,
    years_experience TINYINT NULL
);


-- Catigories Table
CREATE TABLE categories (
    category_id INT AUTO_INCREMENT PRIMARY KEY,
    category_name VARCHAR(100) NOT NULL UNIQUE
);


-- Services Table
CREATE TABLE services (
    service_id VARCHAR(10) PRIMARY KEY,
    freelancer_id VARCHAR(10) NOT NULL,
    title VARCHAR(200) NOT NULL,
    category VARCHAR(100) NOT NULL,
    subcategory VARCHAR(100) NOT NULL,
    description TEXT NOT NULL,
    price DECIMAL(10,2) NOT NULL,
    delivery_time INT NOT NULL,
    revisions_included INT NOT NULL,
    image_1 VARCHAR(255) NOT NULL,
    image_2 VARCHAR(255),
    image_3 VARCHAR(255),
    status ENUM('Active', 'Inactive') NOT NULL DEFAULT 'Active',
    featured_status ENUM('Yes', 'No') NOT NULL DEFAULT 'No',
    created_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (freelancer_id) REFERENCES users(user_id) ON DELETE CASCADE
);


-- Orders Table
CREATE TABLE orders (
    order_id VARCHAR(10) PRIMARY KEY,
    client_id VARCHAR(10) NOT NULL,
    freelancer_id VARCHAR(10) NOT NULL,
    service_id VARCHAR(10) NOT NULL,
    service_title VARCHAR(200) NOT NULL,
    price DECIMAL(10,2) NOT NULL,
    delivery_time INT NOT NULL,
    revisions_included INT NOT NULL,
    requirements TEXT NOT NULL,
    deliverable_notes TEXT,
    status ENUM('Pending', 'In Progress', 'Delivered', 'Completed','Revision Requested', 'Cancelled') NOT NULL DEFAULT 'Pending',
    payment_method VARCHAR(50) NOT NULL,
    order_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    expected_delivery DATE NOT NULL,
    completion_date TIMESTAMP,
    FOREIGN KEY (client_id) REFERENCES users(user_id) ON DELETE CASCADE,
    FOREIGN KEY (freelancer_id) REFERENCES users(user_id) ON DELETE CASCADE,
    FOREIGN KEY (service_id) REFERENCES services(service_id) ON DELETE RESTRICT
);


-- Tracks revision requests Table
CREATE TABLE revision_requests (
    revision_id INT AUTO_INCREMENT PRIMARY KEY,
    order_id VARCHAR(10) NOT NULL,
    revision_notes TEXT NOT NULL,
    revision_file VARCHAR(255),
    request_status ENUM('Pending', 'Accepted', 'Rejected') NOT NULL DEFAULT 'Pending',
    request_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    response_date TIMESTAMP,
    freelancer_response TEXT,
    FOREIGN KEY (order_id) REFERENCES orders(order_id) ON DELETE CASCADE
);


-- 
CREATE TABLE file_attachments (
    file_id INT AUTO_INCREMENT PRIMARY KEY,
    order_id VARCHAR(10) NOT NULL,
    file_path VARCHAR(255) NOT NULL,
    original_filename VARCHAR(255) NOT NULL,
    file_size INT NOT NULL,
    file_type ENUM('requirement', 'deliverable', 'revision') NOT NULL,
    upload_timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id) REFERENCES orders(order_id) ON DELETE CASCADE
);


-- UC2 Lockout Tracking: Failed login attempts table
-- Tracks failed login attempts per email for security lockout (5 attempts in 15 min = 30 min lock)
CREATE TABLE login_attempts (
    email VARCHAR(100) PRIMARY KEY,
    attempt_count INT NOT NULL DEFAULT 0,
    first_attempt_at DATETIME,
    locked_until DATETIME NULL
);


ALTER TABLE users
  ADD COLUMN rating DECIMAL(3,2) DEFAULT 0.00,
  ADD COLUMN professional_title VARCHAR(100) NULL,
  ADD COLUMN bio TEXT NULL,
  ADD COLUMN skills VARCHAR(200) NULL,
  ADD COLUMN years_experience TINYINT NULL;



CREATE TABLE reviews (
    review_id INT AUTO_INCREMENT PRIMARY KEY,

    order_id VARCHAR(10) NOT NULL,
    service_id VARCHAR(10) NOT NULL,
    freelancer_id VARCHAR(10) NOT NULL,
    reviewer_id VARCHAR(10) NOT NULL,

    rating TINYINT NOT NULL,
    comment TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    UNIQUE KEY uq_reviews_order (order_id)
);

