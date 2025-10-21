-- Notifications table for tracking read/unread status
CREATE TABLE IF NOT EXISTS notifications (
    notification_id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT,
    type ENUM('pet', 'appointment', 'forum', 'vaccination', 'message', 'settings') NOT NULL,
    message TEXT NOT NULL,
    related_id INT, -- ID of the related record (pet_id, appointment_id, post_id, vaccination_id, message_id)
    is_read BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
);

-- Add index for better performance
CREATE INDEX idx_notifications_user_read ON notifications(user_id, is_read);
CREATE INDEX idx_notifications_created_at ON notifications(created_at);
