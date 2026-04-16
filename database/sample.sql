-- database/sample_data.sql

USE diu_lost_find;

-- Insert categories
INSERT INTO item_categories (name, icon) VALUES
('Electronics', '💻'),
('ID Card', '🪪'),
('Book', '📚'),
('Bag', '🎒'),
('Key', '🔑'),
('Wallet', '👛'),
('Phone', '📱'),
('Other', '📦');

-- Insert users (passwords are hashed version of 'admin123', 'student123')
INSERT INTO users (name, email, phone, password, role) VALUES
('Admin User', 'admin@diu.edu', '01712345678', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin'),
('John Doe', 'student1@diu.edu', '01712345679', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'student'),
('Jane Smith', 'student2@diu.edu', '01712345680', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'student'),
('Alice Brown', 'student3@diu.edu', '01712345681', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'student');

-- Insert sample items
INSERT INTO items (user_id, type, title, description, category_id, location, date, status) VALUES
(2, 'lost', 'Lost MacBook Pro', 'Silver MacBook Pro 2022 model, lost in library', 1, 'Central Library, 2nd Floor', '2024-01-15', 'approved'),
(3, 'found', 'Found Student ID Card', 'Found ID card near cafeteria', 2, 'Cafeteria Building C', '2024-01-16', 'approved'),
(2, 'lost', 'Lost Wallet', 'Brown leather wallet with ID and cards', 6, 'Academic Building B', '2024-01-14', 'pending'),
(3, 'found', 'Found Keys', 'Set of keys with keychain', 5, 'Main Gate Area', '2024-01-17', 'pending'),
(4, 'lost', 'Lost Smartphone', 'Samsung Galaxy S23, black color', 7, 'Computer Lab 3', '2024-01-13', 'approved');

-- Insert sample claim
INSERT INTO claims (item_id, claimant_id, description, proof_image, contact_info, status) VALUES
(1, 3, 'I lost my MacBook in the library on Jan 15. It has a sticker of DIU logo on the lid.', 'proof_macbook.jpg', '01712345680', 'pending'),
(5, 2, 'This is my phone. It has a specific wallpaper with my photo.', 'proof_phone.jpg', '01712345679', 'pending');