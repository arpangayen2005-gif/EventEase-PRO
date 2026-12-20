CREATE DATABASE IF NOT EXISTS eventease_pro CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE eventease_pro;
CREATE TABLE IF NOT EXISTS users (
 id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(100) NOT NULL, email VARCHAR(160) NOT NULL UNIQUE,
 password VARCHAR(255) NOT NULL, role ENUM('user','admin') NOT NULL DEFAULT 'user',
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS events (
 id INT AUTO_INCREMENT PRIMARY KEY, title VARCHAR(180) NOT NULL, slug VARCHAR(200) NOT NULL UNIQUE,
 category VARCHAR(70) NOT NULL, city VARCHAR(100) NOT NULL DEFAULT 'Kolkata',
 venue VARCHAR(180) NOT NULL, description TEXT NOT NULL, image_url TEXT NULL,
 event_date DATE NOT NULL, event_time TIME NOT NULL, price DECIMAL(10,2) NOT NULL DEFAULT 299,
 total_seats INT NOT NULL DEFAULT 60, featured TINYINT(1) NOT NULL DEFAULT 0,
 status ENUM('published','draft','cancelled') NOT NULL DEFAULT 'published',
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS bookings (
 id INT AUTO_INCREMENT PRIMARY KEY, booking_code VARCHAR(30) NOT NULL UNIQUE,
 user_id INT NOT NULL, event_id INT NOT NULL, seats_json TEXT NOT NULL,
 seat_count INT NOT NULL, amount DECIMAL(10,2) NOT NULL,
 payment_status ENUM('pending','paid','failed','refunded') NOT NULL DEFAULT 'pending',
 booking_status ENUM('confirmed','cancelled','pending') NOT NULL DEFAULT 'pending',
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(user_id) REFERENCES users(id), FOREIGN KEY(event_id) REFERENCES events(id)
);
CREATE TABLE IF NOT EXISTS booking_seats (
 id INT AUTO_INCREMENT PRIMARY KEY, event_id INT NOT NULL, booking_id INT NOT NULL,
 seat_code VARCHAR(10) NOT NULL, UNIQUE KEY unique_event_seat(event_id,seat_code),
 FOREIGN KEY(event_id) REFERENCES events(id), FOREIGN KEY(booking_id) REFERENCES bookings(id) ON DELETE CASCADE
);
CREATE TABLE IF NOT EXISTS reviews (
 id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, event_id INT NOT NULL,
 rating TINYINT NOT NULL, review TEXT NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY one_review(user_id,event_id), FOREIGN KEY(user_id) REFERENCES users(id), FOREIGN KEY(event_id) REFERENCES events(id)
);
CREATE TABLE IF NOT EXISTS favorites (
 user_id INT NOT NULL, event_id INT NOT NULL, PRIMARY KEY(user_id,event_id),
 FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE, FOREIGN KEY(event_id) REFERENCES events(id) ON DELETE CASCADE
);
