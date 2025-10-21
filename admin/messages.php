<?php
session_start();
require_once '../config/database.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../views/header.php");
    exit();
}

$admin_id = $_SESSION['user_id'];

include 'header.php';
?>

<style>
/* --- BASED AND CONSISTENT DESIGN --- */
.chat-page-wrapper {
    width: 100%;
    margin: 0;
    padding: 0;
}
.chat-container {
    display: flex;
    height: 85vh;
    min-height: 500px;
    background: #f3f6fd;
    border-radius: 16px;
    box-shadow: 0 4px 32px rgba(0,0,0,0.07);
    overflow: hidden;
    margin-top: 12px;
}
.chat-sidebar {
    width: 320px;
    background: #fff;
    border-right: 1px solid #e5eaf2;
    display: flex;
    flex-direction: column;
}
.chat-sidebar-header {
    padding: 22px 0 12px 0;
    font-size: 2rem;
    font-weight: 600;
    text-align: center;
    letter-spacing: 1px;
}
.chat-sidebar-search {
    padding: 0 18px 10px 18px;
}
.chat-search-input {
    width: 100%;
    padding: 9px 18px;
    border-radius: 24px;
    border: 1px solid #e3e4e8;
    outline: none;
    font-size: 15px;
    background: #f7f8fb;
    margin-bottom: 8px;
}
.user-list {
    flex: 1;
    overflow-y: auto;
    padding: 0 0 10px 0;
}
/* Custom scrollbar for user-list (matches theme) */
.user-list::-webkit-scrollbar {
    width: 7px;
    background: #ececff;
    border-radius: 8px;
}
.user-list::-webkit-scrollbar-thumb {
    background: #7b95ed;
    border-radius: 8px;
}
.user-list::-webkit-scrollbar-thumb:hover {
    background: #4657b5;
}
.user-list {
    scrollbar-width: thin;
    scrollbar-color: #7b95ed #ececff;
}

.user-list .user {
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 12px 18px;
    border-radius: 10px;
    margin: 0 10px 8px 10px;
    cursor: pointer;
    background: none;
    transition: background 0.18s;
    text-decoration: none;
    color: inherit;
}
.user-list .user.active,
.user-list .user:hover {
    background: #ececff;
}
.user-avatar {
    width: 44px;
    height: 44px;
    border-radius: 50%;
    background: #7b95ed;
    color: #fff;
    font-size: 22px;
    font-weight: 700;
    display: flex;
    align-items: center;
    justify-content: center;
}
.user-details {
    display: flex;
    flex-direction: column;
    gap: 2px;
}
.user-name {
    font-size: 1.08rem;
    font-weight: 500;
    color: #5b5f77;
}
.user-status {
    font-size: 0.96rem;
    color: #7e8596;
}
.user-status.online { color: #74d474; }
.user-status.offline { color: #d77474; }

.chat-main {
    flex: 1;
    display: flex;
    flex-direction: column;
    background: #f3f6fd;
    min-width: 0;
}
.chat-header {
    background: #7b95ed;
    color: #fff;
    padding: 18px 28px;
    display: flex;
    align-items: center;
    gap: 18px;
    border-bottom: 1px solid #e3e4e8;
}
.header-left {
    display: flex;
    align-items: center;
    gap: 12px;
}
.header-user-avatar {
    width: 46px;
    height: 46px;
    border-radius: 50%;
    background: #9f8efb;
    color: #fff;
    font-size: 23px;
    font-weight: 700;
    display: flex;
    align-items: center;
    justify-content: center;
}
.header-user-details {
    display: flex;
    flex-direction: column;
}
.header-user-details h2 {
    font-size: 1.25rem;
    font-weight: 600;
    margin: 0 0 2px 0;
}
.header-user-details p {
    font-size: 0.97rem;
    margin: 0;
    color: #cbe1fd;
}
.header-right {
    margin-left: auto;
    display: flex;
    gap: 16px;
}
.header-icon {
    font-size: 1.3rem;
    opacity: 0.82;
    margin-right: 2px;
    cursor: pointer;
    transition: color 0.18s;
}
.header-icon:hover { color: #e8e8e8; }

.chat-body {
    flex: 1;
    overflow-y: auto;
    padding: 28px 30px 10px 30px;
    background: #f3f6fd;
    display: flex;
    flex-direction: column;
    gap: 6px;
}
/* Custom scrollbar for chat-body (matches theme) */
.chat-body::-webkit-scrollbar {
    width: 8px;
    background: #ececff;
    border-radius: 8px;
}
.chat-body::-webkit-scrollbar-thumb {
    background: #7b95ed;
    border-radius: 8px;
}
.chat-body::-webkit-scrollbar-thumb:hover {
    background: #4657b5;
}
.chat-body {
    scrollbar-width: thin;
    scrollbar-color: #7b95ed #ececff;
}


.message-row {
    display: flex;
    flex-direction: column;
    margin-bottom: 6px;
}
.message-row.sent {
    align-items: flex-end;
}
.message-row.received {
    align-items: flex-start;
}
.message-content {
    background: #e7ebff;
    color: #373e61;
    padding: 15px 18px;
    border-radius: 16px;
    font-size: 1.04rem;
    max-width: 520px;
    word-break: break-word;
    box-shadow: 0 2px 12px rgba(123,149,237,0.08);
}
.message-row.sent .message-content {
    background: #7b95ed;
    color: #fff;
    border-bottom-right-radius: 5px;
}
.message-row.received .message-content {
    background: #e7ebff;
    border-bottom-left-radius: 5px;
}
.message-time {
    font-size: 0.89rem;
    color: #a0a5c2;
    margin-top: 2px;
    margin-bottom: 3px;
    margin-left: 3px;
}
.message-row.sent .message-time { text-align: right; }
.message-row.received .message-time { text-align: left; }
.delete-btn {
    border: none;
    background: none;
    color: #d00;
    cursor: pointer;
    font-size: 13px;
    margin-left: 8px;
    font-weight: 500;
    transition: color 0.2s;
    padding: 0;
}
.delete-btn:hover {
    color: #b30000;
    text-decoration: underline;
}

.chat-input-wrapper {
    background: #fff;
    border-top: 1px solid #e3e4e8;
    padding: 0;
    display: flex;
    align-items: center;
    height: 62px;
}
.chat-input-form {
    width: 100%;
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 0 22px;
}
.chat-input-form .message-input {
    flex: 1;
    border-radius: 22px;
    border: 1px solid #e3e4e8;
    padding: 13px 18px;
    font-size: 1.09rem;
    outline: none;
    background: #f9faff;
}
.chat-input-form .send-button {
    background: #7b95ed;
    color: #fff;
    border: none;
    width: 42px;
    height: 42px;
    border-radius: 50%;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.18rem;
    transition: background 0.18s;
}
.chat-input-form .send-button:hover { background: #4657b5; }

.notif {
    position: fixed;
    top: 24px;
    right: 24px;
    background: #7b95ed;
    color: #fff;
    padding: 13px 28px;
    border-radius: 10px;
    box-shadow: 0 4px 32px rgba(0,0,0,0.08);
    font-size: 1.07rem;
    font-weight: 500;
    z-index: 9999;
    opacity: 0;
    pointer-events: none;
    transition: opacity .3s;
}
.notif.show {
    opacity: 1;
    pointer-events: auto;
}

@media (max-width: 1200px) {
    .chat-container {height: 80vh;}
    .chat-sidebar {width: 220px;}
    .chat-main {padding: 0;}
    .chat-body {padding: 18px 10px 5px 10px;}
}
@media (max-width: 900px) {
    .chat-container {flex-direction:column; height:auto;}
    .chat-sidebar {width:100%; border-right:none;}
}
</style>

<!-- Begin Chat UI Content -->
    <div class="chat-container">
        <!-- Sidebar -->
        <div class="chat-sidebar">
            <div class="chat-sidebar-header">Messages</div>
            <div class="chat-sidebar-search">
                <input type="text" name="search" class="chat-search-input" placeholder="Search contacts..." autocomplete="off">
            </div>
            <div class="user-list"></div>
        </div>
        <!-- Main Chat Area -->
        <div class="chat-main">
            <div class="chat-header">
                <div class="header-left">
                    <div class="header-user-avatar">A</div>
                    <div class="header-user-details">
                        <h2>Admin Chat</h2>
                        <p>Online</p>
                    </div>
                </div>
                <div class="header-right">
                    <span class="header-icon"><i class="fas fa-video"></i></span>
                    <span class="header-icon"><i class="fas fa-phone"></i></span>
                    <span class="header-icon"><i class="fas fa-ellipsis-v"></i></span>
                </div>
            </div>
            <div class="chat-body">
                <div class="message-row received">
                    <div class="message-content">Select a staff to start chatting.</div>
                </div>
            </div>
            <div class="chat-input-wrapper" style="display:none;">
                <form class="chat-input-form" autocomplete="off">
                    <input type="text" name="chat_message" class="message-input" placeholder="Type a message..." required>
                    <button type="submit" class="send-button"><i class="fas fa-paper-plane"></i></button>
                </form>
            </div>
        </div>
    </div>
</div>
<div class="notif" id="notif"></div>
<!-- End Chat UI Content -->

<script>
let selectedUserId = null;
let selectedUserName = null;

// Notification function
function showNotif(txt) {
    const notif = document.getElementById('notif');
    notif.textContent = txt;
    notif.classList.add('show');
    setTimeout(() => notif.classList.remove('show'), 1800);
}

// Load sidebar users
function loadUsers(search='') {
    fetch('chat_api.php?action=users&search='+encodeURIComponent(search))
    .then(r=>r.json())
    .then(users => {
        let ul = document.querySelector('.user-list');
        ul.innerHTML = '';
        users.forEach(u => {
            let el = document.createElement('div');
            el.className = 'user' + ((selectedUserId == u.user_id) ? ' active' : '');
            el.innerHTML = `<div class="user-avatar">${u.username[0].toUpperCase()}</div>
                <div class="user-details">
                  <span class="user-name">${u.username}</span>
                  <span class="user-status ${u.active === 'Online' ? 'online' : 'offline'}">${u.active}</span>
                </div>`;
            el.onclick = () => { selectUser(u.user_id, u.username); };
            ul.appendChild(el);
        });
        if (users.length === 0) ul.innerHTML = '<div class="user">No contacts found.</div>';
        // Update header status if user selected
        if (selectedUserId && users.length > 0) {
            const activeUser = users.find(u => u.user_id == selectedUserId);
            if (activeUser) {
                document.querySelector('.header-user-details p').textContent = activeUser.active;
            }
        }
    });
}

// Search event
document.querySelector('.chat-search-input').addEventListener('keyup', function(e){
    loadUsers(this.value);
});

// Select user & load chat
function selectUser(userId, username) {
    selectedUserId = userId;
    selectedUserName = username;
    document.querySelectorAll('.user').forEach(u=>u.classList.remove('active'));
    [...document.querySelectorAll('.user-list .user')].find(u => u.querySelector('.user-name').textContent === username).classList.add('active');
    document.querySelector('.header-user-avatar').textContent = username[0].toUpperCase();
    document.querySelector('.header-user-details h2').textContent = username;
    loadChat(true); // Always scroll to bottom on load
    document.querySelector('.chat-input-wrapper').style.display = '';
    // Update header status immediately
    loadUsers(document.querySelector('.chat-search-input').value);
}

// Load chat history
function loadChat(scrollToBottom = false) {
    fetch('chat_api.php?action=chat&user_id='+selectedUserId)
    .then(r=>r.json())
    .then(msgs => {
        let cb = document.querySelector('.chat-body');
        cb.innerHTML = '';
        if (msgs.length === 0) {
            cb.innerHTML = `<div class="message-row received"><div class="message-content">No messages yet. Start the conversation!</div></div>`;
            if(scrollToBottom) cb.scrollTop = cb.scrollHeight;
            return;
        }
        msgs.forEach(msg => {
            let rowClass = (msg.sender_id==<?php echo $admin_id; ?>) ? 'sent' : 'received';
            let deleteBtn = '';
            if (rowClass === 'sent' && msg.id) {
                deleteBtn = `<button class="delete-btn" onclick="showDeleteModal(${msg.id})">Delete</button>`;
            }
            cb.innerHTML += `<div class="message-row ${rowClass}">
                <div class="message-content">${msg.message}</div>
                <span class="message-time">${msg.timestamp}${deleteBtn}</span>
            </div>`;
        });
        if (scrollToBottom) {
            cb.scrollTop = cb.scrollHeight;
        }
    });
}

// Send message
document.querySelector('.chat-input-form').addEventListener('submit', function(e){
    e.preventDefault();
    if (!selectedUserId) return;
    let msg = this.chat_message.value;
    fetch('chat_api.php?action=send', {
        method:'POST',
        headers: {'Content-Type':'application/x-www-form-urlencoded'},
        body: 'user_id='+selectedUserId+'&message='+encodeURIComponent(msg)
    })
    .then(r=>r.json())
    .then(res=>{
        if(res.success){
            this.chat_message.value = '';
            // After sending, reload chat and scroll to bottom
            loadChat(true);
            loadUsers(document.querySelector('.chat-search-input').value);
        }
    });
});

// Custom modal for delete confirmation (matches design)
function showDeleteModal(msgId) {
    let oldModal = document.getElementById('delete-modal');
    if (oldModal) oldModal.remove();

    let modal = document.createElement('div');
    modal.id = 'delete-modal';
    modal.style.position = 'fixed';
    modal.style.top = 0;
    modal.style.left = 0;
    modal.style.width = '100vw';
    modal.style.height = '100vh';
    modal.style.background = 'rgba(0,0,0,0.18)';
    modal.style.display = 'flex';
    modal.style.alignItems = 'center';
    modal.style.justifyContent = 'center';
    modal.style.zIndex = 99999;

    modal.innerHTML = `
        <div style="background:#fff; border-radius:14px; box-shadow:0 8px 40px rgba(0,0,0,0.10); padding:34px 32px 24px 32px; min-width:340px; max-width:92vw;">
            <div style="font-size:1.23rem;font-weight:600;color:#232355;margin-bottom:18px;">Delete Message</div>
            <div style="font-size:1.05rem;color:#676787;margin-bottom:22px;">Are you sure you want to delete this message?</div>
            <div style="display:flex;gap:12px;">
                <button id="modal-ok-btn" style="border:none;background:#7b95ed;color:#fff;font-weight:600;padding:8px 28px;border-radius:6px;cursor:pointer;font-size:1rem;">Delete</button>
                <button id="modal-cancel-btn" style="border:none;background:#ececff;color:#232355;padding:8px 18px;border-radius:6px;cursor:pointer;font-size:1rem;">Cancel</button>
            </div>
        </div>
    `;
    document.body.appendChild(modal);

    document.getElementById('modal-ok-btn').onclick = function() {
        unsendMessage(msgId);
        modal.remove();
    };
    document.getElementById('modal-cancel-btn').onclick = function() {
        modal.remove();
    };
}

// Unsend message
function unsendMessage(msgId) {
    fetch('chat_api.php?action=delete', {
        method:'POST',
        headers: {'Content-Type':'application/x-www-form-urlencoded'},
        body: 'msg_id='+msgId
    })
    .then(r=>r.json())
    .then(res=>{
        if(res.success){
            loadChat(true); // scroll to bottom after delete
            showNotif("Message deleted successfully!");
            loadUsers(document.querySelector('.chat-search-input').value);
        }
    });
}

// Initial load
loadUsers();

// Auto-refresh sidebar and chat header/messages every 1 second
setInterval(() => {
    loadUsers(document.querySelector('.chat-search-input').value); // refresh sidebar and header status
    if (selectedUserId) loadChat(); // refresh chat and header (no scroll here)
}, 1000); // every 1 second

// Always scroll to bottom on initial chat load after selecting a user (even page reload)
document.addEventListener('DOMContentLoaded', function() {
    // If a user is already selected (e.g. after reload), scroll to bottom
    if (selectedUserId) {
        loadChat(true); // scroll to bottom
    }
});
</script>

<?php include '../views/handler.php'; ?>