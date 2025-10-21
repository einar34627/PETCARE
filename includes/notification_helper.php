<?php
// Notification helper function
function createNotification($conn, $admin_user_id, $type, $message, $related_id = null) {
    // Get admin user ID (assuming admin has user_id = 1, adjust as needed)
    $stmt = $conn->prepare("SELECT user_id FROM users WHERE role = 'admin' LIMIT 1");
    $stmt->execute();
    $admin = $stmt->get_result()->fetch_assoc();
    
    if ($admin) {
        $admin_user_id = $admin['user_id'];
        
        $stmt = $conn->prepare("INSERT INTO notifications (user_id, type, message, related_id) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("issi", $admin_user_id, $type, $message, $related_id);
        return $stmt->execute();
    }
    
    return false;
}

// Generic function to create a notification for a specific user (admin or regular user)
function createUserNotification($conn, $target_user_id, $type, $message, $related_id = null) {
    $stmt = $conn->prepare("INSERT INTO notifications (user_id, type, message, related_id) VALUES (?, ?, ?, ?)");
    $stmt->bind_param("issi", $target_user_id, $type, $message, $related_id);
    return $stmt->execute();
}

// Function to create pet notification
function createPetNotification($conn, $username, $pet_name) {
    $message = "$username added new pet: $pet_name";
    return createNotification($conn, null, 'pet', $message);
}

// Function to create appointment notification
function createAppointmentNotification($conn, $username, $pet_name, $appointment_date) {
    $formatted_date = date('M d, Y', strtotime($appointment_date));
    $message = "$username scheduled appointment for $pet_name on $formatted_date";
    return createNotification($conn, null, 'appointment', $message);
}

// Function to create forum notification
function createForumNotification($conn, $username, $post_title) {
    $message = "$username created a new forum post: $post_title";
    return createNotification($conn, null, 'forum', $message);
}

// Function to notify a user about appointment status updates (completed/cancelled)
function notifyAppointmentStatusToUser($conn, $user_id, $pet_name, $appointment_date, $status, $appointment_id) {
    $formatted_date = date('M d, Y h:i A', strtotime($appointment_date));
    if ($status === 'completed') {
        $message = "Your appointment for $pet_name on $formatted_date was marked completed.";
    } elseif ($status === 'cancelled') {
        $message = "Your appointment for $pet_name on $formatted_date was cancelled by admin.";
    } else {
        $message = "Your appointment for $pet_name on $formatted_date was updated.";
    }
    return createUserNotification($conn, $user_id, 'appointment', $message, $appointment_id);
}

// Function to notify a user when vaccination is added to their pet
function notifyVaccinationToUser($conn, $user_id, $pet_name, $vaccine_name, $date_given, $next_due_date, $vaccination_id) {
    $dg = $date_given ? date('M d, Y', strtotime($date_given)) : 'N/A';
    $nd = $next_due_date ? date('M d, Y', strtotime($next_due_date)) : 'N/A';
    $message = "New vaccination added for $pet_name: $vaccine_name on $dg. Next due $nd.";
    return createUserNotification($conn, $user_id, 'vaccination', $message, $vaccination_id);
}
?>
