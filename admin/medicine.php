<?php
session_start();
require_once '../config/database.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../views/header.php");
    exit();
}

$create_notifications_table = "
CREATE TABLE IF NOT EXISTS notifications (
    notification_id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT,
    type ENUM('pet', 'appointment', 'forum', 'vaccination', 'message') NOT NULL,
    message TEXT NOT NULL,
    related_id INT,
    is_read BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
)";
$conn->query($create_notifications_table);

function generateTransactionNumber($conn) {
    do {
        $year = date("Y");
        $letters = strtoupper(chr(rand(65, 90)) . chr(rand(65, 90)));
        $digits = str_pad(rand(0, 999999), 6, '0', STR_PAD_LEFT);
        $transaction_number = $year . "-" . $letters . "-" . $digits;

        $stmt = $conn->prepare("SELECT COUNT(*) as cnt FROM pharmacy WHERE t_number = ?");
        $stmt->bind_param("s", $transaction_number);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_assoc();
    } while ($result['cnt'] > 0);

    return $transaction_number;
}

// Handle AJAX CRUD: add, edit, delete
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $response = ['status' => 'error', 'message' => 'Something went wrong!'];
    // ADD
    if ($_POST['action'] === 'add') {
        $t_number     = $_POST['t_number'];
        $pet_owner_id = $_POST['pet_owner'];
        $medicine     = $_POST['medicine'];
        $quantity     = $_POST['quantity'];
        $price        = $_POST['price'];

        $username = '';
        $user_stmt = $conn->prepare("SELECT username FROM users WHERE user_id = ?");
        $user_stmt->bind_param("i", $pet_owner_id);
        $user_stmt->execute();
        $user_stmt->bind_result($username);
        $user_stmt->fetch();
        $user_stmt->close();

        $stmt = $conn->prepare("INSERT INTO pharmacy (t_number, pet_owner, medicine_name, quantity, price, datetransac, user_id) 
                                VALUES (?, ?, ?, ?, ?, NOW(), ?)");
        $stmt->bind_param("sssidi", $t_number, $username, $medicine, $quantity, $price, $pet_owner_id);

        if ($stmt->execute()) {
            $transactionID = $stmt->insert_id;

            $zero = 0.00;
            $pending = 'Pending';
            $null = NULL;

            $pharm_stmt = $conn->prepare("SELECT datetransac FROM pharmacy WHERE transactionID = ?");
            $pharm_stmt->bind_param("i", $transactionID);
            $pharm_stmt->execute();
            $pharm_stmt->bind_result($datetransac);
            $pharm_stmt->fetch();
            $pharm_stmt->close();

            $billing_stmt = $conn->prepare("INSERT INTO billing (transactionID, t_number, pet_owner, medicine_name, quantity, price, datetransac, amount_paid, status, paid_date, user_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $billing_stmt->bind_param(
                "isssidsdssi",
                $transactionID, $t_number, $username, $medicine, $quantity, $price, $datetransac, $zero, $pending, $null, $pet_owner_id
            );
            if (!$billing_stmt->execute()) {
                $response = ["status" => "error", "message" => "Billing insert error: " . $billing_stmt->error];
                $billing_stmt->close();
                $stmt->close();
                $conn->close();
                echo json_encode($response);
                exit;
            }
            $billing_stmt->close();

            $response = ["status" => "success", "message" => "Transaction successfully saved!"];
        } else {
            $response = ["status" => "error", "message" => "Database error: " . $stmt->error];
        }

        $stmt->close();
        $conn->close();
        echo json_encode($response);
        exit;
    }
    // EDIT
    if ($_POST['action'] === 'edit') {
        $transactionID = $_POST['transactionID'];
        $medicine      = $_POST['medicine'];
        $quantity      = $_POST['quantity'];
        $price         = $_POST['price'];

        $stmt = $conn->prepare("UPDATE pharmacy SET medicine_name = ?, quantity = ?, price = ? WHERE transactionID = ?");
        $stmt->bind_param("sdsi", $medicine, $quantity, $price, $transactionID);

        if ($stmt->execute()) {
            $billing_stmt = $conn->prepare("UPDATE billing SET medicine_name = ?, quantity = ?, price = ? WHERE transactionID = ?");
            $billing_stmt->bind_param("sdsi", $medicine, $quantity, $price, $transactionID);

            if ($billing_stmt->execute()) {
                $response = ["status" => "success", "message" => "Transaction successfully updated!"];
            } else {
                $response = ["status" => "error", "message" => "Billing update error: " . $billing_stmt->error];
            }
            $billing_stmt->close();
        } else {
            $response = ["status" => "error", "message" => "Pharmacy update error: " . $stmt->error];
        }

        $stmt->close();
        $conn->close();
        echo json_encode($response);
        exit;
    }
    // DELETE
    if ($_POST['action'] === 'delete') {
        $transactionID = $_POST['transactionID'];

        $billing_stmt = $conn->prepare("DELETE FROM billing WHERE transactionID = ?");
        $billing_stmt->bind_param("i", $transactionID);
        $billing_success = $billing_stmt->execute();
        $billing_stmt->close();

        $stmt = $conn->prepare("DELETE FROM pharmacy WHERE transactionID = ?");
        $stmt->bind_param("i", $transactionID);
        $pharmacy_success = $stmt->execute();
        $stmt->close();

        $conn->close();

        if ($billing_success && $pharmacy_success) {
            $response = ["status" => "success", "message" => "Transaction successfully deleted!"];
        } else {
            $response = ["status" => "error", "message" => "Error deleting transaction."];
        }
        echo json_encode($response);
        exit;
    }
}

$sql = "
  SELECT 
    transactionID,
    t_number,
    pet_owner,
    medicine_name,
    quantity,
    price,
    datetransac
  FROM pharmacy
  ORDER BY datetransac DESC
";
$records = $conn->query($sql);
if ($records === false) {
    die("Query failed: " . $conn->error);
}

include 'header.php';
?>

<style>
    .stat-card {
        border: none;
        border-radius: 15px;
        box-shadow: 0 4px 20px rgba(0,0,0,0.1);
        transition: transform 0.3s ease;
    }
    .stat-card:hover {
        transform: translateY(-5px);
    }
    .stat-icon {
        font-size: 2.5rem;
        background: linear-gradient(45deg, #4e73df, #2e59d9);
        -webkit-background-clip: text;
        -webkit-text-fill-color: transparent;
    }
    .data-card {
        border: none;
        border-radius: 15px;
        box-shadow: 0 4px 20px rgba(0,0,0,0.1);
    }
    .data-card .card-header {
        background: linear-gradient(45deg, #4e73df, #2e59d9);
        color: white;
        border-radius: 15px 15px 0 0;
    }
    .badge-custom {
        padding: 8px 12px;
        border-radius: 8px;
    }
    .table-hover tbody tr:hover {
        background-color: rgba(78,115,223,0.05);
    }
</style>

<div class="container-fluid px-4">
    <div class="pagetitle fs-3">
        <i class="fas fa-tablets"></i> Pet Pharmacy
    </div>
    <div class="content">
        <div class="mb-4 mt-4">
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addTransactionModal">
                <i class="fas fa-plus me-2"></i>Create Transaction
            </button>
        </div>
        <div class="card mb-4 medical-table">
            <div class="card-header fs-5">
                <i class="fas fa-capsules me-1"></i>
                Transactions
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead>
                            <tr>
                                <th>Transaction ID</th>
                                <th>Transaction Number</th>
                                <th>Pet Owner</th>
                                <th>Medicine</th>
                                <th>Quantity</th>
                                <th>Price</th>
                                <th>Transaction Date</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while ($r = $records->fetch_assoc()): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($r['transactionID']); ?></td>
                                <td><?php echo htmlspecialchars($r['t_number']); ?></td>
                                <td><?php echo htmlspecialchars($r['pet_owner']); ?></td>
                                <td><?php echo htmlspecialchars($r['medicine_name']); ?></td>
                                <td><?php echo htmlspecialchars($r['quantity']); ?></td>
                                <td><?php echo htmlspecialchars($r['price']); ?></td>
                                <td><?php echo htmlspecialchars($r['datetransac']); ?></td>
                                <td>
                                    <button class="btn btn-primary btn-sm edit-btn"
                                            data-id="<?php echo $r['transactionID']; ?>"
                                            data-medicine="<?php echo htmlspecialchars($r['medicine_name']); ?>"
                                            data-quantity="<?php echo htmlspecialchars($r['quantity']); ?>"
                                            data-price="<?php echo htmlspecialchars($r['price']); ?>"
                                            data-bs-toggle="modal" data-bs-target="#editTransactionModal">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <button class="btn btn-danger btn-sm delete-btn"
                                            data-id="<?php echo $r['transactionID']; ?>"
                                            data-bs-toggle="modal" data-bs-target="#deleteTransactionModal">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include '../views/handler.php'; ?>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="//cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
const medicines = [
    // DOG MEDICINES
    { name: "PetTabs (For Dog)", species: "Dog", price: 299 },
    { name: "NexGard (For Dog)", species: "Dog", price: 525 },
    { name: "Simparica (For Dog)", species: "Dog", price: 499 },
    { name: "PetDerm (For Dog)", species: "Dog", price: 379 },
    { name: "Stronghold (For Dog)", species: "Dog", price: 350 },
    // CAT MEDICINES
    { name: "PetTabs (For Cat)", species: "Cat", price: 289 },
    { name: "Frontline Plus (For Cat)", species: "Cat", price: 450 },
    { name: "Bravecto (For Cat)", species: "Cat", price: 470 },
    { name: "PetDerm (For Cat)", species: "Cat", price: 355 },
    { name: "Stronghold (For Cat)", species: "Cat", price: 340 },
    // FISH MEDICINES
    { name: "AquaSafe (For Fish)", species: "Fish", price: 120 },
    { name: "Melafix (For Fish)", species: "Fish", price: 145 },
    // BIRD MEDICINES
    { name: "AvianVax (For Bird)", species: "Bird", price: 220 },
    { name: "OrniVax (For Bird)", species: "Bird", price: 250 },
    // RABBIT MEDICINES
    { name: "RabbitStim (For Rabbit)", species: "Rabbit", price: 199 },
    { name: "BeneBac (For Rabbit)", species: "Rabbit", price: 215 },
    // HAMSTER MEDICINES
    { name: "HamsterVite (For Hamster)", species: "Hamster", price: 105 },
    { name: "HamsterCare (For Hamster)", species: "Hamster", price: 120 }
];

$(document).ready(function () {
    // Populate medicine select
    function populateMedicineSelect(selectId) {
        let html = `<option value="">Select Medicine</option>`;
        // Group by species
        const grouped = {};
        medicines.forEach(med => {
            if (!grouped[med.species]) grouped[med.species] = [];
            grouped[med.species].push(med);
        });
        Object.keys(grouped).forEach(species => {
            html += `<optgroup label="${species}">`;
            grouped[species].forEach(med => {
                html += `<option value="${med.name}" data-price="${med.price}">${med.name} - ₱${med.price}</option>`;
            });
            html += `</optgroup>`;
        });
        $(selectId).html(html);
    }
    populateMedicineSelect("#medicineSelect");
    populateMedicineSelect("#editMedicine");

    // Set price on medicine select (add)
    $("#medicineSelect").on("change", function () {
        const price = $(this).find("option:selected").data("price") || 0;
        $("#quantityInput").val(1);
        $("#priceInput").val(price);
        $("#priceInput").prop("readonly", true);
    });

    // Dynamic price calculation on quantity (add)
    $("#quantityInput").on("input", function () {
        const quantity = parseInt($(this).val()) || 1;
        const pricePerUnit = $("#medicineSelect").find("option:selected").data("price") || 0;
        $("#priceInput").val(quantity * pricePerUnit);
    });

    // Set price on medicine select (edit)
    $("#editMedicine").on("change", function () {
        const price = $(this).find("option:selected").data("price") || 0;
        $("#editQuantity").val(1);
        $("#editPrice").val(price);
        $("#editPrice").prop("readonly", true);
    });

    // Dynamic price calculation on quantity (edit)
    $("#editQuantity").on("input", function () {
        const quantity = parseInt($(this).val()) || 1;
        const pricePerUnit = $("#editMedicine").find("option:selected").data("price") || 0;
        $("#editPrice").val(quantity * pricePerUnit);
    });

    // ADD
    $("#addTransactionForm").on("submit", function (e) {
        e.preventDefault();
        var form = $(this);
        var data = form.serialize() + "&action=add";
        $.ajax({
            url: "process_transaction.php",
            type: "POST",
            data: data,
            dataType: "json",
            success: function (response) {
                if (response.status === "success") {
                    Swal.fire({
                        icon: "success",
                        title: "Transaction Added!",
                        text: response.message,
                        showConfirmButton: false,
                        timer: 2000
                    }).then(() => {
                        location.reload();
                    });
                } else {
                    Swal.fire({
                        icon: "error",
                        title: "Error",
                        text: response.message
                    });
                }
            },
            error: function () {
                Swal.fire({
                    icon: "error",
                    title: "Server Error",
                    text: "Something went wrong, please try again."
                });
            }
        });
    });

    // EDIT BUTTON: populate modal
    $('.edit-btn').click(function () {
        $('#editTransactionID').val($(this).data('id'));
        $('#editMedicine').val($(this).data('medicine'));
        $('#editQuantity').val($(this).data('quantity'));
        $('#editPrice').val($(this).data('price'));
        // Set price per unit according to medicine
        const pricePerUnit = $("#editMedicine").find("option:selected").data("price") || 0;
        const quantity = parseInt($(this).data('quantity')) || 1;
        $("#editPrice").val(quantity * pricePerUnit);
        $("#editPrice").prop("readonly", true);
    });

    // EDIT
    $("#editTransactionForm").on("submit", function (e) {
        e.preventDefault();
        var form = $(this);
        var data = form.serialize() + "&action=edit";
        $.ajax({
            url: "process_transaction.php",
            type: "POST",
            data: data,
            dataType: "json",
            success: function (response) {
                if (response.status === "success") {
                    Swal.fire({
                        icon: "success",
                        title: "Transaction Updated!",
                        text: response.message,
                        showConfirmButton: false,
                        timer: 2000
                    }).then(() => {
                        location.reload();
                    });
                } else {
                    Swal.fire({
                        icon: "error",
                        title: "Error",
                        text: response.message
                    });
                }
            },
            error: function () {
                Swal.fire({
                    icon: "error",
                    title: "Server Error",
                    text: "Something went wrong, please try again."
                });
            }
        });
    });

    // DELETE BUTTON: populate modal
    $('.delete-btn').click(function () {
        $('#deleteTransactionID').val($(this).data('id'));
    });

    // DELETE
    $("#deleteTransactionForm").on("submit", function (e) {
        e.preventDefault();
        var form = $(this);
        var data = form.serialize() + "&action=delete";
        $.ajax({
            url: "process_transaction.php",
            type: "POST",
            data: data,
            dataType: "json",
            success: function (response) {
                if (response.status === "success") {
                    Swal.fire({
                        icon: "success",
                        title: "Transaction Deleted!",
                        text: response.message,
                        showConfirmButton: false,
                        timer: 2000
                    }).then(() => {
                        location.reload();
                    });
                } else {
                    Swal.fire({
                        icon: "error",
                        title: "Error",
                        text: response.message
                    });
                }
            },
            error: function () {
                Swal.fire({
                    icon: "error",
                    title: "Server Error",
                    text: "Something went wrong, please try again."
                });
            }
        });
    });
});
</script>

<!-- Add Transaction Modal -->
<div class="modal fade" id="addTransactionModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered ">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add New Transaction</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" id="addTransactionForm">
                <div class="modal-body">
                    <div class="col-md-8 mb-3">
                        <label class="form-label">Transaction Number</label>
                        <input type="text" class="form-control" name="t_number" 
                        value="<?php echo generateTransactionNumber($conn); ?>" readonly required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Pet Owner</label>
                        <select class="form-select" name="pet_owner" required>
                            <option value="">Select Pet Owner</option>
                            <?php
                            $user_stmt = $conn->prepare("SELECT user_id, username FROM users WHERE role = 'user' ORDER BY username ASC");
                            $user_stmt->execute();
                            $user_result = $user_stmt->get_result();
                            while ($user = $user_result->fetch_assoc()): ?>
                                <option value="<?php echo $user['user_id']; ?>"><?php echo htmlspecialchars($user['username']); ?></option>
                            <?php endwhile; $user_stmt->close(); ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Medicine Name</label>
                        <select name="medicine" id="medicineSelect" class="form-select" required>
                        </select>
                    </div>
                    <div class="d-flex mb-3"> 
                        <div class="col-md-4 me-2">
                            <label class="form-label">Quantity</label>
                            <input type="number" class="form-control" name="quantity" id="quantityInput" min="1" value="1" required>
                        </div>
                        <div class="col-md-7">
                            <label class="form-label">Price</label>
                            <input class="form-control text-end" name="price" id="priceInput" readonly required>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-danger" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success">Process</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Transaction Modal -->
<div class="modal fade" id="editTransactionModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered ">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Edit Transaction</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" id="editTransactionForm">
                <div class="modal-body">
                    <input type="hidden" name="transactionID" id="editTransactionID">
                    <div class="mb-3">
                        <label class="form-label">Medicine Name</label>
                        <select name="medicine" id="editMedicine" class="form-select" required>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Quantity</label>
                        <input type="number" class="form-control" name="quantity" id="editQuantity" min="1" value="1" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Price</label>
                        <input class="form-control text-end" name="price" id="editPrice" readonly required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-danger" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success">Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Delete Transaction Modal -->
<div class="modal fade" id="deleteTransactionModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered ">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Delete Transaction</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" id="deleteTransactionForm">
                <div class="modal-body">
                    <input type="hidden" name="transactionID" id="deleteTransactionID">
                    <p>Are you sure you want to delete this transaction?</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger">Delete</button>
                </div>
            </form>
        </div>
    </div>
</div>