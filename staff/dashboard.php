<?php
session_start();
require_once '../config/database.php';
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'staff') {
    header('Location: ../login.php');
    exit();
}
include 'header.php';
?>
<style>
    .quick-grid { display:grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap:16px; }
    .quick-card { background:#fff; border:1px solid #e5eaf2; border-radius:12px; padding:18px; display:flex; align-items:center; gap:14px; text-decoration:none; color:inherit; }
    .quick-card .icon { width:42px; height:42px; border-radius:10px; background:#ececff; display:flex; align-items:center; justify-content:center; color:#7b95ed; font-size:1.2rem; }
    .quick-card .text { display:flex; flex-direction:column; }
    .quick-card .text .title { font-weight:600; }
    .quick-card .text .desc { color:#7e8596; font-size:.95rem; }
</style>
<h1 style="margin-top:4px;">Welcome, <?php echo htmlspecialchars($_SESSION['username'] ?? 'Staff'); ?></h1>
<p style="color:#7e8596;">Access your tools below.</p>
<div class="quick-grid">
    <a class="quick-card" href="billing.php">
        <div class="icon"><i class="fas fa-file-invoice-dollar"></i></div>
        <div class="text">
            <div class="title">Billing & Analytics</div>
            <div class="desc">View invoices, revenue, and trends</div>
        </div>
    </a>
    <a class="quick-card" href="messages.php">
        <div class="icon"><i class="fas fa-comments"></i></div>
        <div class="text">
            <div class="title">Messages</div>
            <div class="desc">Chat with admin accounts</div>
        </div>
    </a>
</div>
<?php include '../views/handler.php'; ?>
</div></main></div></body></html>