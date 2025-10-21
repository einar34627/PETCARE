<?php
include "../config/database.php"; // your database connection

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $t_number     = $_POST['t_number'];
    $pet_owner_id = $_POST['pet_owner']; // user_id
    $medicine     = $_POST['medicine'];
    $quantity     = $_POST['quantity'];
    $price        = $_POST['price'];

    // Get username for display (optional, if you want to store username in pharmacy table)
    $username = '';
    $user_stmt = $conn->prepare("SELECT username FROM users WHERE user_id = ?");
    $user_stmt->bind_param("i", $pet_owner_id);
    $user_stmt->execute();
    $user_stmt->bind_result($username);
    $user_stmt->fetch();
    $user_stmt->close();

    // Insert into DB (store user_id and username for traceability)
    $stmt = $conn->prepare("INSERT INTO pharmacy (t_number, pet_owner, medicine_name, quantity, price, datetransac, user_id) 
                            VALUES (?, ?, ?, ?, ?, NOW(), ?)");
    $stmt->bind_param("sssidi", $t_number, $username, $medicine, $quantity, $price, $pet_owner_id);

    if ($stmt->execute()) {
        // Get the last inserted transactionID
        $transactionID = $stmt->insert_id;

        // Insert into billing table (copy all details, set status to Pending, amount_paid to 0, paid_date NULL)
        $zero = 0.00;
        $pending = 'Pending';
        $null = NULL;

        // Get transaction date from pharmacy (to match datetransac)
        $pharm_stmt = $conn->prepare("SELECT datetransac FROM pharmacy WHERE transactionID = ?");
        $pharm_stmt->bind_param("i", $transactionID);
        $pharm_stmt->execute();
        $pharm_stmt->bind_result($datetransac);
        $pharm_stmt->fetch();
        $pharm_stmt->close();

        // Insert to billing
        $billing_stmt = $conn->prepare("INSERT INTO billing (transactionID, t_number, pet_owner, medicine_name, quantity, price, datetransac, amount_paid, status, paid_date, user_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $billing_stmt->bind_param(
            "isssidsdssi",
            $transactionID,         // transactionID
            $t_number,              // t_number
            $username,              // pet_owner (username)
            $medicine,              // medicine_name
            $quantity,              // quantity
            $price,                 // price
            $datetransac,           // datetransac (from pharmacy)
            $zero,                  // amount_paid
            $pending,               // status
            $null,                  // paid_date
            $pet_owner_id           // user_id
        );
        if (!$billing_stmt->execute()) {
            echo json_encode(["status" => "error", "message" => "Billing insert error: " . $billing_stmt->error]);
            $billing_stmt->close();
            $stmt->close();
            $conn->close();
            exit;
        }
        $billing_stmt->close();

        // To ensure pending latest is at the top in your dashboard:
        // Make sure your JS or API sorts by status='Pending' first, then datetransac DESC.
        // No change needed here, but your SELECT for invoice list should be:
        // SELECT * FROM billing ORDER BY (status='Pending') DESC, datetransac DESC

        echo json_encode(["status" => "success", "message" => "Transaction successfully saved!"]);
    } else {
        echo json_encode(["status" => "error", "message" => "Database error: " . $stmt->error]);
    }

    $stmt->close();
    $conn->close();
}
?>