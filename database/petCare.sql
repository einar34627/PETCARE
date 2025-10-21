CREATE DATABASE pet_care_db;
USE pet_care_db;

CREATE TABLE users (
    user_id INT PRIMARY KEY AUTO_INCREMENT,
    username VARCHAR(50) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    role ENUM('admin', 'user', 'staff') DEFAULT 'user',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE pets (
    pet_id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT,
    name VARCHAR(50) NOT NULL,
    species VARCHAR(50),
    breed VARCHAR(50),
    birth_date DATE,
    weight DECIMAL(5,2),
    gender ENUM('male', 'female', 'unknown'),
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
);

CREATE TABLE medical_records (
    record_id INT PRIMARY KEY AUTO_INCREMENT,
    pet_id INT,
    visit_date DATE NOT NULL,
    diagnosis TEXT,
    treatment TEXT,
    vet_name VARCHAR(100),
    next_visit_date DATE,
    FOREIGN KEY (pet_id) REFERENCES pets(pet_id) ON DELETE CASCADE
);

CREATE TABLE vaccinations (
    vaccination_id INT PRIMARY KEY AUTO_INCREMENT,
    pet_id INT,
    vaccine_name VARCHAR(100) NOT NULL,
    date_given DATE NOT NULL,
    next_due_date DATE,
    vet_name VARCHAR(100),
    FOREIGN KEY (pet_id) REFERENCES pets(pet_id) ON DELETE CASCADE
);

CREATE TABLE appointments (
    appointment_id INT PRIMARY KEY AUTO_INCREMENT,
    pet_id INT,
    user_id INT,
    appointment_type ENUM(
        'routine_checkup',
        'vaccination',
        'grooming',
        'dental',
        'surgery',
        'laboratory',
        'xray',
        'emergency',
        'physical_therapy',
        'behavioral',
        'nutrition',
        'deworming',
        'microchipping',
        'other'
    ),
    appointment_date DATETIME NOT NULL,
    status ENUM('scheduled', 'completed', 'cancelled') DEFAULT 'scheduled',
    notes TEXT,
    FOREIGN KEY (pet_id) REFERENCES pets(pet_id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
);


CREATE TABLE reminders (
    reminder_id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT,
    pet_id INT,
    reminder_type VARCHAR(50) NOT NULL,
    reminder_date DATETIME NOT NULL,
    description TEXT,
    is_recurring BOOLEAN DEFAULT FALSE,
    recurring_interval VARCHAR(50),
    status ENUM('active', 'completed', 'dismissed') DEFAULT 'active',
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    FOREIGN KEY (pet_id) REFERENCES pets(pet_id) ON DELETE CASCADE
);

CREATE TABLE forum_categories (
    category_id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    description TEXT
);

CREATE TABLE forum_posts (
    post_id INT PRIMARY KEY AUTO_INCREMENT,
    category_id INT,
    user_id INT,
    title VARCHAR(200) NOT NULL,
    content TEXT NOT NULL,
    is_pinned BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (category_id) REFERENCES forum_categories(category_id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
);

CREATE TABLE forum_comments (
    comment_id INT PRIMARY KEY AUTO_INCREMENT,
    post_id INT,
    user_id INT,
    content TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (post_id) REFERENCES forum_posts(post_id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
);

CREATE TABLE pet_diet (
    diet_id INT PRIMARY KEY AUTO_INCREMENT,
    pet_id INT,
    food_name VARCHAR(100),
    quantity VARCHAR(50),
    frequency VARCHAR(50),
    special_instructions TEXT,
    FOREIGN KEY (pet_id) REFERENCES pets(pet_id) ON DELETE CASCADE
);

INSERT INTO users (username, email, password, role) 
VALUES ('admin', 'admin@petcare.com', '$2y$10$', 'admin');

INSERT INTO forum_categories (name, description) VALUES
('General Discussion', 'General topics about pets and pet care'),
('Health & Medical', 'Discuss pet health issues and medical advice'),
('Training & Behavior', 'Tips and discussions about pet training and behavior'),
('Nutrition & Diet', 'Share knowledge about pet nutrition and dietary needs'),
('Adoption & Rescue', 'Topics related to pet adoption and rescue efforts'),
('Breed Specific', 'Discussions about specific pet breeds'),
('Events & Meetups', 'Pet-related events and community meetups'),
('Product Reviews', 'Reviews and recommendations for pet products');
