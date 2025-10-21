<?php
session_start();
require_once '../config/database.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../views/header.php");
    exit();
}

if (isset($_POST['create_post'])) {
    $category_id = $_POST['category_id'];
    $title = $_POST['title'];
    $content = $_POST['content'];
    $is_pinned = isset($_POST['is_pinned']) ? 1 : 0;
    
    $stmt = $conn->prepare("INSERT INTO forum_posts (category_id, user_id, title, content, is_pinned) VALUES (?, ?, ?, ?, ?)");
    $stmt->bind_param("iissi", $category_id, $_SESSION['user_id'], $title, $content, $is_pinned);
    $stmt->execute();
}

if (isset($_POST['edit_post'])) {
    $post_id = $_POST['post_id'];
    $title = $_POST['title'];
    $content = $_POST['content'];
    $is_pinned = isset($_POST['is_pinned']) ? 1 : 0;
    
    $stmt = $conn->prepare("UPDATE forum_posts SET title = ?, content = ?, is_pinned = ? WHERE post_id = ?");
    $stmt->bind_param("ssii", $title, $content, $is_pinned, $post_id);
    $stmt->execute();
}

if (isset($_POST['delete_post'])) {
    $post_id = $_POST['post_id'];
    $stmt = $conn->prepare("DELETE FROM forum_posts WHERE post_id = ?");
    $stmt->bind_param("i", $post_id);
    $stmt->execute();
}

if (isset($_POST['add_comment'])) {
    $post_id = $_POST['post_id'];
    $content = $_POST['content'];
    
    $stmt = $conn->prepare("INSERT INTO forum_comments (post_id, user_id, content) VALUES (?, ?, ?)");
    $stmt->bind_param("iis", $post_id, $_SESSION['user_id'], $content);
    $stmt->execute();
}

if (isset($_POST['delete_comment'])) {
    $comment_id = $_POST['comment_id'];
    $stmt = $conn->prepare("DELETE FROM forum_comments WHERE comment_id = ?");
    $stmt->bind_param("i", $comment_id);
    $stmt->execute();
}

include 'header.php';

$stmt = $conn->prepare("SELECT * FROM forum_categories");
$stmt->execute();
$categories = $stmt->get_result();

$stmt = $conn->prepare("
    SELECT p.*, c.name as category_name, u.username, 
           (SELECT COUNT(*) FROM forum_comments WHERE post_id = p.post_id) as comment_count 
    FROM forum_posts p 
    JOIN forum_categories c ON p.category_id = c.category_id 
    JOIN users u ON p.user_id = u.user_id 
    ORDER BY p.created_at DESC
");
$stmt->execute();
$posts = $stmt->get_result();
?>

<style>
.forum-container {
    padding: 2rem 0;
}

.forum-card {
    border: none;
    border-radius: 15px;
    box-shadow: 0 4px 20px rgba(0,0,0,0.08);
    margin-bottom: 1.5rem;
    transition: transform 0.3s ease;
}

.forum-card:hover {
    transform: translateY(-5px);
}

.forum-header {
    background: linear-gradient(45deg, #4e73df, #2e59d9);
    color: white;
    padding: 1.5rem;
    border-radius: 15px 15px 0 0;
}

.category-badge {
    background: rgba(255,255,255,0.2);
    padding: 0.4rem 1rem;
    border-radius: 20px;
    font-size: 0.9rem;
}

.post-meta {
    font-size: 0.9rem;
    color: rgba(255,255,255,0.8);
}

.post-content {
    padding: 1.5rem;
    font-size: 1.1rem;
    line-height: 1.6;
}

.comment-section {
    background: #f8f9fc;
    padding: 1.5rem;
    border-radius: 0 0 15px 15px;
}

.comment-item {
    background: white;
    padding: 1rem;
    border-radius: 10px;
    margin-bottom: 1rem;
    box-shadow: 0 2px 10px rgba(0,0,0,0.05);
}

.comment-author {
    font-weight: 600;
    color: #4e73df;
}

.comment-time {
    font-size: 0.85rem;
    color: #858796;
}

.comment-form {
    margin-top: 1.5rem;
}

.comment-input {
    border-radius: 25px;
    padding: 0.8rem 1.2rem;
    border: 2px solid #e3e6f0;
}

.comment-input:focus {
    border-color: #4e73df;
    box-shadow: none;
}

.comment-submit {
    border-radius: 25px;
    padding: 0.8rem 1.5rem;
}

.pinned-indicator {
    position: absolute;
    top: 1rem;
    right: 1rem;
    background: rgba(255,255,255,0.9);
    padding: 0.5rem 1rem;
    border-radius: 20px;
    color: #4e73df;
    font-weight: 500;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
}

.action-buttons {
    position: absolute;
    top: 1rem;
    right: 1rem;
}

.action-buttons .btn {
    padding: 0.5rem;
    width: 35px;
    height: 35px;
    border-radius: 50%;
    margin-left: 0.5rem;
    background: rgba(255,255,255,0.9);
    color: #4e73df;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
}

.create-post-btn {
    padding: 1rem 2rem;
    border-radius: 30px;
    font-weight: 500;
    box-shadow: 0 4px 15px rgba(78,115,223,0.2);
}

.modal-content {
    border-radius: 15px;
    border: none;
}

.modal-header {
    background: #4e73df;
    color: white;
    border-radius: 15px 15px 0 0;
}

.modal-footer {
    border-top: none;
    padding: 1.5rem;
}
</style>


<div class="container-fluid px-4">
    <h1 class="mt-4">Forum Management</h1>
    <ol class="breadcrumb mb-4">
        <li class="breadcrumb-item active">Manage Forum Posts and Comments</li>
    </ol>


    <div class="mb-4">
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createPostModal">
            <i class="fas fa-plus me-2"></i>Create New Post
        </button>
    </div>

    <?php while ($post = $posts->fetch_assoc()): ?>
        <div class="card forum-card post-card <?php echo $post['is_pinned'] ? 'pinned-post' : ''; ?>">
            <div class="card-header d-flex justify-content-between align-items-center">
                <div>
                    <h5 class="mb-0">
                        <?php if ($post['is_pinned']): ?>
                            <i class="fas fa-thumbtack me-2"></i>
                        <?php endif; ?>
                        <?php echo htmlspecialchars($post['title']); ?>
                    </h5>
                    <small class="text-muted">
                        Posted in <?php echo htmlspecialchars($post['category_name']); ?> by 
                        <?php echo htmlspecialchars($post['username']); ?> on 
                        <?php echo date('M d, Y', strtotime($post['created_at'])); ?>
                    </small>
                </div>
                <div>
                    <button class="btn btn-primary btn-sm" data-bs-toggle="modal" 
                            data-bs-target="#editModal<?php echo $post['post_id']; ?>">
                        <i class="fas fa-edit"></i>
                    </button>
                    <button class="btn btn-danger btn-sm" data-bs-toggle="modal" 
                            data-bs-target="#deleteModal<?php echo $post['post_id']; ?>">
                        <i class="fas fa-trash"></i>
                    </button>
                </div>
            </div>
            <div class="card-body">
                <p class="card-text"><?php echo nl2br(htmlspecialchars($post['content'])); ?></p>
            </div>
            <div class="card-footer comment-section">
                <h6><i class="fas fa-comments me-2"></i>Comments (<?php echo $post['comment_count']; ?>)</h6>
                <?php
                $stmt = $conn->prepare("
                    SELECT c.*, u.username 
                    FROM forum_comments c 
                    JOIN users u ON c.user_id = u.user_id 
                    WHERE c.post_id = ? 
                    ORDER BY c.created_at DESC
                ");
                $stmt->bind_param("i", $post['post_id']);
                $stmt->execute();
                $comments = $stmt->get_result();
                ?>
                
                <?php while ($comment = $comments->fetch_assoc()): ?>
                    <div class="d-flex justify-content-between align-items-center mt-3">
                        <div>
                            <strong><?php echo htmlspecialchars($comment['username']); ?>:</strong>
                            <?php echo htmlspecialchars($comment['content']); ?>
                            <small class="text-muted d-block">
                                <?php echo date('M d, Y h:i A', strtotime($comment['created_at'])); ?>
                            </small>
                        </div>
                        <form method="POST" class="d-inline">
                            <input type="hidden" name="comment_id" value="<?php echo $comment['comment_id']; ?>">
                            <button type="submit" name="delete_comment" class="btn btn-danger btn-sm">
                                <i class="fas fa-trash"></i>
                            </button>
                        </form>
                    </div>
                <?php endwhile; ?>

                <form method="POST" class="mt-3">
                    <input type="hidden" name="post_id" value="<?php echo $post['post_id']; ?>">
                    <div class="input-group">
                        <input type="text" class="form-control" name="content" placeholder="Add a comment..." required>
                        <button type="submit" name="add_comment" class="btn btn-primary">
                            <i class="fas fa-paper-plane"></i>
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <div class="modal fade" id="editModal<?php echo $post['post_id']; ?>" tabindex="-1">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">Edit Post</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <form method="POST">
                        <div class="modal-body">
                            <input type="hidden" name="post_id" value="<?php echo $post['post_id']; ?>">
                            <div class="mb-3">
                                <label class="form-label">Title</label>
                                <input type="text" class="form-control" name="title" 
                                       value="<?php echo htmlspecialchars($post['title']); ?>" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Content</label>
                                <textarea class="form-control" name="content" rows="5" required><?php echo htmlspecialchars($post['content']); ?></textarea>
                            </div>
                            <div class="mb-3 form-check">
                                <input type="checkbox" class="form-check-input" name="is_pinned" id="pin<?php echo $post['post_id']; ?>" 
                                       <?php echo $post['is_pinned'] ? 'checked' : ''; ?>>
                                <label class="form-check-label" for="pin<?php echo $post['post_id']; ?>">Pin this post</label>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                            <button type="submit" name="edit_post" class="btn btn-primary">Save Changes</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="modal fade" id="deleteModal<?php echo $post['post_id']; ?>" tabindex="-1">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">Delete Post</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        Are you sure you want to delete this post?
                    </div>
                    <div class="modal-footer">
                        <form method="POST">
                            <input type="hidden" name="post_id" value="<?php echo $post['post_id']; ?>">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" name="delete_post" class="btn btn-danger">Delete</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    <?php endwhile; ?>
</div>

<div class="modal fade" id="createPostModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Create New Post</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Category</label>
                        <select class="form-select" name="category_id" required>
                            <?php while ($category = $categories->fetch_assoc()): ?>
                                <option value="<?php echo $category['category_id']; ?>">
                                    <?php echo htmlspecialchars($category['name']); ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Title</label>
                        <input type="text" class="form-control" name="title" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Content</label>
                        <textarea class="form-control" name="content" rows="5" required></textarea>
                    </div>
                    <div class="mb-3 form-check">
                        <input type="checkbox" class="form-check-input" name="is_pinned" id="pinNewPost">
                        <label class="form-check-label" for="pinNewPost">Pin this post</label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="submit" name="create_post" class="btn btn-primary">Create Post</button>
                </div>
            </form>
        </div>
    </div>
</div>

    <?php include '../views/handler.php'; ?>
