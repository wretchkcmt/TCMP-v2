<?php
session_start();
date_default_timezone_set('Asia/Kolkata');

// Auto-process deliveries when inbox is loaded
try {
    $pdo = new PDO("mysql:host=localhost;dbname=time_capsule;charset=utf8mb4", 'root', '');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec("SET time_zone = '+05:30'");
    
    $current_time = date('Y-m-d H:i:s');
    
    $stmt = $pdo->prepare("
        UPDATE capsules 
        SET status = 'delivered', delivered_at = NOW() 
        WHERE status = 'scheduled' 
        AND delivery_time <= ?
    ");
    $stmt->execute([$current_time]);
    
} catch (PDOException $e) {
    error_log("Inbox auto-delivery error: " . $e->getMessage());
}

// Redirect if not logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$user_name = $_SESSION['user_name'];

$error = '';
$success = '';

// Handle delete request
if (isset($_GET['delete']) && !empty($_GET['delete'])) {
    try {
        $pdo = new PDO("mysql:host=localhost;dbname=time_capsule;charset=utf8mb4", 'root', '');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        
        // First, get the capsule to verify ownership and get attachments
        $stmt = $pdo->prepare("SELECT * FROM capsules WHERE id = ? AND recipient_id = ?");
        $stmt->execute([$_GET['delete'], $user_id]);
        $capsule = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($capsule) {
            // Delete associated attachments
            $stmt = $pdo->prepare("SELECT file_path FROM attachments WHERE capsule_id = ?");
            $stmt->execute([$capsule['id']]);
            $attachments = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            foreach ($attachments as $attachment) {
                if (file_exists($attachment['file_path'])) {
                    unlink($attachment['file_path']);
                }
            }
            
            // Delete attachments from database
            $stmt = $pdo->prepare("DELETE FROM attachments WHERE capsule_id = ?");
            $stmt->execute([$capsule['id']]);
            
            // Delete the capsule
            $stmt = $pdo->prepare("DELETE FROM capsules WHERE id = ?");
            $stmt->execute([$capsule['id']]);
            
            $success = "Time capsule deleted successfully!";
        } else {
            $error = "Time capsule not found or you don't have permission to delete it.";
        }
    } catch (PDOException $e) {
        $error = "System error. Please try again later.";
        error_log("Delete Capsule Error: " . $e->getMessage());
    }
}

// Get all delivered capsules for this user
try {
    $pdo = new PDO("mysql:host=localhost;dbname=time_capsule;charset=utf8mb4", 'root', '');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    $stmt = $pdo->prepare("
        SELECT c.*, 
               u.name as sender_name,
               u.email as sender_email,
               (SELECT COUNT(*) FROM attachments WHERE capsule_id = c.id) as attachment_count
        FROM capsules c
        LEFT JOIN users u ON c.user_id = u.id
        WHERE c.recipient_id = ? 
        AND c.status = 'delivered'
        ORDER BY c.delivered_at DESC
    ");
    $stmt->execute([$user_id]);
    $delivered_capsules = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get attachments for each capsule
    foreach ($delivered_capsules as $key => $capsule) {
        $stmt = $pdo->prepare("SELECT * FROM attachments WHERE capsule_id = ? ORDER BY uploaded_at ASC");
        $stmt->execute([$capsule['id']]);
        $delivered_capsules[$key]['attachments'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
} catch (PDOException $e) {
    die("Database error. Please try again later.");
}
?>
<?php
// Handle report submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reason_type'])) {
    $capsule_id = $_POST['capsule_id'] ?? 0;
    $reason_type = $_POST['reason_type'] ?? '';
    $reason_details = $_POST['reason_details'] ?? '';
    
    if (empty($capsule_id) || empty($reason_type)) {
        $error = "Please select a reason for reporting.";
    } else {
        try {
            // Verify the capsule exists and belongs to the current user as recipient
            $stmt = $pdo->prepare("SELECT id FROM capsules WHERE id = ? AND recipient_id = ?");
            $stmt->execute([$capsule_id, $user_id]);
            $capsule = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$capsule) {
                $error = "Capsule not found or you don't have permission to report it.";
            } else {
                // Get reason text based on type
                $reason_texts = [
                    'inappropriate_content' => 'Inappropriate Content',
                    'spam' => 'Spam or Scam',
                    'harassment' => 'Harassment or Bullying',
                    'illegal_content' => 'Illegal Content',
                    'other' => 'Other'
                ];
                
                $reason_text = $reason_texts[$reason_type] ?? 'Other';
                if (!empty($reason_details)) {
                    $reason_text .= ": " . $reason_details;
                }
                
                // Insert report
                $stmt = $pdo->prepare("
                    INSERT INTO reports (reporter_id, capsule_id, reason, status, created_at)
                    VALUES (?, ?, ?, 'pending', NOW())
                ");
                $stmt->execute([$user_id, $capsule_id, $reason_text]);
                
                $success = "Thank you for your report! Our moderation team will review this content shortly.";
            }
        } catch (PDOException $e) {
            $error = "System error. Please try again later.";
            error_log("Report Submission Error: " . $e->getMessage());
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Inbox • Time Capsule Messenger</title>
  <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;500;600&family=Playfair+Display:wght@600&display=swap" rel="stylesheet">
  <style>
    * {
      margin: 0;
      padding: 0;
      box-sizing: border-box;
    }

    body {
      font-family: 'Montserrat', sans-serif;
      background-color: #000;
      color: #fff;
      min-height: 100vh;
    }

    .container {
      max-width: 1200px;
      margin: 0 auto;
      padding: 40px 20px;
    }

    .header {
      display: flex;
      align-items: center;
      justify-content: space-between;
      margin-bottom: 40px;
    }

    .header-left {
      display: flex;
      align-items: center;
      gap: 25px;
    }

    .back-btn {
      width: 45px;
      height: 45px;
      border-radius: 50%;
      background: rgba(255, 255, 255, 0.1);
      display: flex;
      align-items: center;
      justify-content: center;
      color: #fff;
      font-size: 1.2rem;
      text-decoration: none;
      transition: all 0.3s ease;
    }

    .back-btn:hover {
      background: rgba(255, 255, 255, 0.2);
      transform: translateY(-2px);
    }

    .header-title {
      font-family: 'Playfair Display', serif;
      font-size: 2.5rem;
      font-weight: 600;
      color: #fff;
      letter-spacing: -0.5px;
    }

    /* Status messages */
    .alert {
      padding: 18px;
      border-radius: 12px;
      margin-bottom: 30px;
      font-size: 1.1rem;
      font-weight: 500;
      text-align: center;
    }

    .alert-error {
      background: rgba(255, 89, 89, 0.15);
      color: #ff5959;
      border: 1px solid rgba(255, 89, 89, 0.3);
    }

    .alert-success {
      background: rgba(85, 239, 196, 0.15);
      color: #55efc4;
      border: 1px solid rgba(85, 239, 196, 0.3);
    }

    /* Empty state */
    .empty-state {
      text-align: center;
      padding: 80px 40px;
      background: rgba(25, 25, 25, 0.5);
      border: 1px solid #2a2a2a;
      border-radius: 20px;
      margin: 40px 0;
    }

    .empty-icon {
      font-size: 5rem;
      margin-bottom: 25px;
      opacity: 0.3;
      color: #444;
    }

    .empty-title {
      font-size: 2rem;
      font-weight: 600;
      color: #fff;
      margin-bottom: 15px;
    }

    .empty-desc {
      font-size: 1.1rem;
      color: #999;
      max-width: 600px;
      margin: 0 auto 30px;
      line-height: 1.6;
    }

    /* Capsule list */
    .capsule-list {
      display: grid;
      gap: 30px;
    }

    .capsule-card {
      background: rgba(25, 25, 25, 0.8);
      backdrop-filter: blur(10px);
      border: 1px solid #2a2a2a;
      border-radius: 20px;
      padding: 35px;
      box-shadow: 0 5px 25px rgba(0, 0, 0, 0.2);
      transition: all 0.3s ease;
      position: relative;
      overflow: hidden;
    }

    .capsule-card:hover {
      border-color: #444;
      transform: translateY(-3px);
      box-shadow: 0 15px 40px rgba(0, 0, 0, 0.3);
    }

    .capsule-header {
      display: flex;
      justify-content: space-between;
      align-items: flex-start;
      margin-bottom: 25px;
      flex-wrap: wrap;
      gap: 20px;
    }

    .sender-info {
      display: flex;
      align-items: center;
      gap: 16px;
    }

    .sender-avatar {
      width: 56px;
      height: 56px;
      border-radius: 50%;
      background: linear-gradient(135deg, #55efc4, #74b9ff);
      display: flex;
      align-items: center;
      justify-content: center;
      font-weight: 600;
      font-size: 1.4rem;
      flex-shrink: 0;
    }

    .sender-details {
      flex: 1;
    }

    .sender-name {
      font-size: 1.4rem;
      font-weight: 600;
      color: #fff;
      margin-bottom: 5px;
    }

    .sender-email {
      font-size: 0.9rem;
      color: #999;
      margin-bottom: 15px;
    }

    .delivery-info {
      text-align: right;
      font-size: 0.95rem;
      color: #aaa;
    }

    .delivery-date {
      font-weight: 600;
      color: #55efc4;
      display: block;
      margin-bottom: 5px;
    }

    .capsule-title {
      font-size: 1.8rem;
      font-weight: 600;
      color: #fff;
      margin-bottom: 20px;
      line-height: 1.3;
      word-break: break-word;
    }

    .capsule-content {
      font-size: 1.1rem;
      color: #ccc;
      line-height: 1.8;
      margin-bottom: 30px;
      white-space: pre-wrap;
      word-break: break-word;
    }

    /* Attachments section */
    .attachments-section {
      margin-bottom: 30px;
    }

    .attachments-header {
      display: flex;
      align-items: center;
      gap: 10px;
      margin-bottom: 20px;
      padding-bottom: 15px;
      border-bottom: 1px solid #333;
    }

    .attachments-header i {
      color: #55efc4;
      font-size: 1.3rem;
    }

    .attachments-header h3 {
      font-size: 1.3rem;
      font-weight: 600;
      color: #fff;
    }

    .attachments-grid {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
      gap: 20px;
      margin-bottom: 30px;
    }

    .attachment-item {
      background: rgba(255, 255, 255, 0.05);
      border: 1px solid #333;
      border-radius: 16px;
      overflow: hidden;
      transition: all 0.3s ease;
    }

    .attachment-item:hover {
      border-color: #55efc4;
      transform: translateY(-3px);
    }

    .attachment-preview {
      width: 100%;
      height: 150px;
      display: flex;
      align-items: center;
      justify-content: center;
      background: #222;
      position: relative;
      overflow: hidden;
    }

    .attachment-preview img {
      width: 100%;
      height: 100%;
      object-fit: cover;
      transition: transform 0.3s ease;
    }

    .attachment-preview img:hover {
      transform: scale(1.05);
    }

    .attachment-preview video {
      width: 100%;
      height: 100%;
      object-fit: cover;
    }

    .attachment-preview .file-icon {
      font-size: 3rem;
      color: #55efc4;
    }

    .attachment-info {
      padding: 15px;
    }

    .attachment-name {
      font-size: 0.95rem;
      font-weight: 600;
      color: #fff;
      margin-bottom: 8px;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }

    .attachment-meta {
      display: flex;
      justify-content: space-between;
      align-items: center;
      font-size: 0.8rem;
      color: #888;
    }

    .attachment-actions {
      display: flex;
      gap: 10px;
      margin-top: 15px;
    }

    .attachment-btn {
      padding: 8px 16px;
      border-radius: 30px;
      font-size: 0.85rem;
      font-weight: 500;
      cursor: pointer;
      transition: all 0.3s ease;
      display: flex;
      align-items: center;
      gap: 6px;
      border: none;
    }

    .btn-download {
      background: transparent;
      border: 1px solid #55efc4;
      color: #55efc4;
    }

    .btn-download:hover {
      background: rgba(85, 239, 196, 0.1);
    }

    .btn-view {
      background: transparent;
      border: 1px solid #6c5ce7;
      color: #6c5ce7;
    }

    .btn-view:hover {
      background: rgba(108, 92, 231, 0.1);
    }

    /* Media viewer modal */
    .media-modal-overlay {
      position: fixed;
      top: 0;
      left: 0;
      width: 100%;
      height: 100%;
      background: rgba(0, 0, 0, 0.9);
      display: flex;
      align-items: center;
      justify-content: center;
      z-index: 2000;
      opacity: 0;
      visibility: hidden;
      transition: all 0.3s ease;
    }

    .media-modal-overlay.active {
      opacity: 1;
      visibility: visible;
    }

    .media-modal {
      background: #1a1a1a;
      border-radius: 20px;
      padding: 30px;
      width: 90%;
      max-width: 800px;
      max-height: 90vh;
      overflow: auto;
      position: relative;
      transform: scale(0.9);
      transition: all 0.3s ease;
    }

    .media-modal-overlay.active .media-modal {
      transform: scale(1);
    }

    .modal-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 20px;
      padding-bottom: 15px;
      border-bottom: 1px solid #333;
    }

    .modal-title {
      font-size: 1.4rem;
      font-weight: 600;
      color: #fff;
    }

    .close-media-modal {
      background: transparent;
      border: none;
      color: #888;
      font-size: 1.5rem;
      cursor: pointer;
      transition: all 0.3s ease;
    }

    .close-media-modal:hover {
      color: #fff;
    }

    .media-content {
      text-align: center;
      max-width: 100%;
      margin: 0 auto;
    }

    .media-content img {
      max-width: 100%;
      max-height: 70vh;
      border-radius: 16px;
      box-shadow: 0 10px 30px rgba(0, 0, 0, 0.3);
    }

    .media-content video {
      max-width: 100%;
      max-height: 70vh;
      border-radius: 16px;
      box-shadow: 0 10px 30px rgba(0, 0, 0, 0.3);
    }

    .media-content audio {
      width: 100%;
      margin: 20px 0;
    }

    .media-content iframe {
      width: 100%;
      height: 600px;
      border-radius: 16px;
      border: none;
    }

    /* Capsule actions */
    .capsule-actions {
      display: flex;
      gap: 15px;
      justify-content: flex-end;
      flex-wrap: wrap;
      padding-top: 20px;
      border-top: 1px solid #333;
    }

    .action-btn {
      padding: 12px 24px;
      border-radius: 30px;
      font-size: 0.95rem;
      font-weight: 600;
      text-decoration: none;
      cursor: pointer;
      transition: all 0.3s ease;
      display: flex;
      align-items: center;
      gap: 8px;
      border: none;
    }

    .btn-delete {
      background: transparent;
      border: 2px solid #ff5959;
      color: #ff5959;
    }

    .btn-delete:hover {
      background: rgba(255, 89, 89, 0.1);
      color: #ff7675;
    }
    .btn-report {
  background: transparent;
  border: 2px solid #ffbd59;
  color: #ffbd59;
}

.btn-report:hover {
  background: rgba(255, 189, 89, 0.1);
  color: #ffcd56;
}

    /* Responsive Design */
    @media (max-width: 768px) {
      .container {
        padding: 20px;
      }
      
      .header {
        flex-direction: column;
        align-items: flex-start;
        gap: 20px;
      }
      
      .header-left {
        gap: 15px;
      }
      
      .back-btn {
        width: 40px;
        height: 40px;
        font-size: 1.1rem;
      }
      
      .header-title {
        font-size: 2rem;
      }
      
      .capsule-header {
        flex-direction: column;
        align-items: flex-start;
      }
      
      .delivery-info {
        text-align: left;
        margin-top: 15px;
      }
      
      .capsule-title {
        font-size: 1.5rem;
      }
      
      .attachments-grid {
        grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
      }
      
      .attachment-preview {
        height: 120px;
      }
    }

    @media (max-width: 480px) {
      .header-title {
        font-size: 1.8rem;
      }
      
      .capsule-card {
        padding: 25px;
      }
      
      .sender-avatar {
        width: 48px;
        height: 48px;
        font-size: 1.2rem;
      }
      
      .sender-name {
        font-size: 1.2rem;
      }
      
      .capsule-title {
        font-size: 1.4rem;
      }
      
      .capsule-actions {
        flex-direction: column;
        gap: 10px;
      }
      
      .action-btn {
        width: 100%;
        justify-content: center;
      }
    }

    /* Confirmation modal */
    .modal-overlay {
      position: fixed;
      top: 0;
      left: 0;
      width: 100%;
      height: 100%;
      background: rgba(0, 0, 0, 0.7);
      display: flex;
      align-items: center;
      justify-content: center;
      z-index: 1000;
      opacity: 0;
      visibility: hidden;
      transition: all 0.3s ease;
    }

    .modal-overlay.active {
      opacity: 1;
      visibility: visible;
    }

    .modal {
      background: #1a1a1a;
      border: 1px solid #333;
      border-radius: 20px;
      padding: 40px;
      width: 90%;
      max-width: 500px;
      box-shadow: 0 20px 50px rgba(0, 0, 0, 0.5);
      transform: translateY(-50px);
      transition: all 0.3s ease;
    }

    .modal-overlay.active .modal {
      transform: translateY(0);
    }

    .modal-header {
      text-align: center;
      margin-bottom: 30px;
    }

    .modal-title {
      font-size: 1.8rem;
      font-weight: 600;
      color: #ff5959;
      margin-bottom: 15px;
    }

    .modal-message {
      font-size: 1.1rem;
      color: #ccc;
      line-height: 1.6;
      margin-bottom: 30px;
    }

    .modal-actions {
      display: flex;
      gap: 20px;
      justify-content: center;
    }

    .modal-btn {
      padding: 14px 32px;
      border-radius: 30px;
      font-size: 1.1rem;
      font-weight: 600;
      cursor: pointer;
      transition: all 0.3s ease;
    }

    .btn-cancel {
      background: transparent;
      border: 2px solid #6c5ce7;
      color: #6c5ce7;
    }

    .btn-cancel:hover {
      background: rgba(108, 92, 231, 0.1);
      color: #a29bfe;
    }

    .btn-confirm {
      background: #ff5959;
      color: white;
      border: none;
    }

    .btn-confirm:hover {
      background: #ff7675;
      transform: translateY(-2px);
    }

    .close-modal {
      position: absolute;
      top: 20px;
      right: 20px;
      width: 36px;
      height: 36px;
      border: none;
      background: transparent;
      color: #888;
      font-size: 1.5rem;
      cursor: pointer;
      transition: all 0.3s ease;
    }

    .close-modal:hover {
      color: #fff;
    }
  </style>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>

  <div class="container">
    <div class="header">
      <div class="header-left">
        <a href="dashboard.php" class="back-btn">
          <i class="fas fa-arrow-left"></i>
        </a>
        <h1 class="header-title">Inbox</h1>
      </div>
    </div>

    <?php if ($error): ?>
      <div class="alert alert-error">
        <i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?>
      </div>
    <?php endif; ?>

    <?php if ($success): ?>
      <div class="alert alert-success">
        <i class="fas fa-check-circle"></i> <?= htmlspecialchars($success) ?>
      </div>
    <?php endif; ?>

    <?php if (empty($delivered_capsules)): ?>
      <div class="empty-state">
        <i class="fas fa-envelope-open-text empty-icon"></i>
        <h2 class="empty-title">Your Inbox is Empty</h2>
        <p class="empty-desc">Time capsules sent to you will appear here when they're delivered from the future. You can also send messages to yourself to receive later.</p>
        <a href="compose.php" class="empty-cta" style="display: inline-block; padding: 16px 40px; background: linear-gradient(135deg, #6c5ce7, #a29bfe); color: white; border-radius: 30px; font-size: 1.1rem; font-weight: 600; text-decoration: none; transition: all 0.3s ease; display: flex; align-items: center; gap: 10px;">
          <i class="fas fa-pen"></i> Send a Capsule to Yourself
        </a>
      </div>
    <?php else: ?>
      <div class="capsule-list">
        <?php foreach ($delivered_capsules as $capsule): ?>
          <div class="capsule-card">
            <div class="capsule-header">
              <div class="sender-info">
                <div class="sender-avatar"><?= strtoupper(substr($capsule['sender_name'], 0, 1)) ?></div>
                <div class="sender-details">
                  <div class="sender-name"><?= htmlspecialchars($capsule['sender_name']) ?></div>
                  <div class="sender-email"><?= htmlspecialchars($capsule['sender_email']) ?></div>
                </div>
              </div>
              <div class="delivery-info">
                <span class="delivery-date">Delivered</span>
                <span><?= date('M j, Y \a\t g:i A', strtotime($capsule['delivered_at'])) ?></span>
              </div>
            </div>
            
            <h2 class="capsule-title"><?= htmlspecialchars($capsule['title'] ?: 'Untitled Message') ?></h2>
            <div class="capsule-content"><?= nl2br(htmlspecialchars($capsule['content'])) ?></div>
            
            <?php if (!empty($capsule['attachments'])): ?>
            <div class="attachments-section">
              <div class="attachments-header">
                <i class="fas fa-paperclip"></i>
                <h3>Attachments (<?= count($capsule['attachments']) ?>)</h3>
              </div>
              <div class="attachments-grid">
                <?php foreach ($capsule['attachments'] as $attachment): ?>
                  <?php
                  $file_extension = strtolower(pathinfo($attachment['file_path'], PATHINFO_EXTENSION));
                  $is_image = in_array($file_extension, ['jpg', 'jpeg', 'png', 'gif']);
                  $is_video = in_array($file_extension, ['mp4', 'webm', 'ogg']);
                  $is_audio = in_array($file_extension, ['mp3', 'wav', 'ogg']);
                  $is_pdf = $file_extension === 'pdf';
                  ?>
                  <div class="attachment-item">
                    <div class="attachment-preview">
                      <?php if ($is_image): ?>
                        <img src="<?= htmlspecialchars($attachment['file_path']) ?>" alt="Attachment" onclick="showMediaModal('<?= htmlspecialchars($attachment['file_path']) ?>', 'image')">
                      <?php elseif ($is_video): ?>
                        <video controls>
                          <source src="<?= htmlspecialchars($attachment['file_path']) ?>" type="<?= htmlspecialchars($attachment['file_type']) ?>">
                          Your browser does not support the video tag.
                        </video>
                      <?php elseif ($is_audio): ?>
                        <i class="fas fa-music file-icon"></i>
                      <?php elseif ($is_pdf): ?>
                        <i class="fas fa-file-pdf file-icon"></i>
                      <?php else: ?>
                        <i class="fas fa-file file-icon"></i>
                      <?php endif; ?>
                    </div>
                    <div class="attachment-info">
                      <div class="attachment-name"><?= htmlspecialchars(basename($attachment['file_path'])) ?></div>
                      <div class="attachment-meta">
                        <span><?= round($attachment['file_size'] / 1024, 2) ?> KB</span>
                        <span><?= date('m/d/Y', strtotime($attachment['uploaded_at'])) ?></span>
                      </div>
                      <div class="attachment-actions">
                        <a href="<?= htmlspecialchars($attachment['file_path']) ?>" download class="attachment-btn btn-download">
                          <i class="fas fa-download"></i> Download
                        </a>
                        <?php if ($is_image || $is_video || $is_pdf): ?>
                        <button type="button" class="attachment-btn btn-view" onclick="showMediaModal('<?= htmlspecialchars($attachment['file_path']) ?>', '<?= $is_image ? 'image' : ($is_video ? 'video' : 'pdf') ?>')">
                          <i class="fas fa-eye"></i> View
                        </button>
                        <?php elseif ($is_audio): ?>
                        <button type="button" class="attachment-btn btn-view" onclick="showMediaModal('<?= htmlspecialchars($attachment['file_path']) ?>', 'audio')">
                          <i class="fas fa-play"></i> Play
                        </button>
                        <?php endif; ?>
                      </div>
                    </div>
                  </div>
                <?php endforeach; ?>
              </div>
            </div>
            <?php endif; ?>
            
            <div class="capsule-actions">
  <button type="button" class="action-btn btn-report" onclick="showReportModal(<?= $capsule['id'] ?>)">
    <i class="fas fa-flag"></i> Report
  </button>
  <button type="button" class="action-btn btn-delete" onclick="showDeleteModal(<?= $capsule['id'] ?>)">
    <i class="fas fa-trash"></i> Delete
  </button>
</div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

  <!-- Media Viewer Modal -->
  <div class="media-modal-overlay" id="mediaModal">
    <div class="media-modal">
      <div class="modal-header">
        <h3 class="modal-title">Attachment Viewer</h3>
        <button class="close-media-modal" onclick="hideMediaModal()">&times;</button>
      </div>
      <div class="media-content" id="mediaContent">
        <!-- Content will be injected here by JavaScript -->
      </div>
    </div>
  </div>

  <!-- Delete Confirmation Modal -->
  <div class="modal-overlay" id="deleteModal">
    <div class="modal">
      <button class="close-modal" onclick="hideDeleteModal()">&times;</button>
      <div class="modal-header">
        <h3 class="modal-title">Confirm Deletion</h3>
        <p class="modal-message">Are you sure you want to delete this time capsule? This action cannot be undone.</p>
      </div>
      <div class="modal-actions">
        <button class="modal-btn btn-cancel" onclick="hideDeleteModal()">Cancel</button>
        <a href="#" class="modal-btn btn-confirm" id="confirmDelete">Delete</a>
      </div>
    </div>
  </div>

  <script>
    let currentDeleteId = null;
    let currentMediaType = null;
    let currentMediaPath = null;
    
    function showDeleteModal(capsuleId) {
        currentDeleteId = capsuleId;
        document.getElementById('confirmDelete').href = `inbox.php?delete=${capsuleId}`;
        document.getElementById('deleteModal').classList.add('active');
        document.body.style.overflow = 'hidden';
    }
    
    function hideDeleteModal() {
        document.getElementById('deleteModal').classList.remove('active');
        document.body.style.overflow = 'auto';
        currentDeleteId = null;
    }
    
    function showMediaModal(filePath, type) {
        currentMediaType = type;
        currentMediaPath = filePath;
        const mediaContent = document.getElementById('mediaContent');
        
        if (type === 'image') {
            mediaContent.innerHTML = `<img src="${filePath}" alt="Attachment">`;
        } else if (type === 'video') {
            mediaContent.innerHTML = `
                <video controls autoplay style="max-width: 100%; max-height: 70vh; border-radius: 16px; box-shadow: 0 10px 30px rgba(0, 0, 0, 0.3);">
                    <source src="${filePath}" type="video/mp4">
                    Your browser does not support the video tag.
                </video>
            `;
        } else if (type === 'audio') {
            mediaContent.innerHTML = `
                <audio controls autoplay style="width: 100%; margin: 20px 0;">
                    <source src="${filePath}" type="audio/mpeg">
                    Your browser does not support the audio element.
                </audio>
            `;
        } else if (type === 'pdf') {
            mediaContent.innerHTML = `
                <iframe src="${filePath}" width="100%" height="600px" style="border-radius: 16px; border: none;"></iframe>
            `;
        }
        
        document.getElementById('mediaModal').classList.add('active');
        document.body.style.overflow = 'hidden';
    }
    
    function hideMediaModal() {
        document.getElementById('mediaModal').classList.remove('active');
        document.body.style.overflow = 'auto';
        currentMediaType = null;
        currentMediaPath = null;
        document.getElementById('mediaContent').innerHTML = '';
    }
    
    // Close modals when clicking outside
    document.getElementById('deleteModal').addEventListener('click', function(e) {
        if (e.target === this) {
            hideDeleteModal();
        }
    });
    
    document.getElementById('mediaModal').addEventListener('click', function(e) {
        if (e.target === this) {
            hideMediaModal();
        }
    });
    
    // Close modals with Escape key
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            if (document.getElementById('deleteModal').classList.contains('active')) {
                hideDeleteModal();
            } else if (document.getElementById('mediaModal').classList.contains('active')) {
                hideMediaModal();
            }
        }
    });
    
    // Add smooth animations to cards
    document.addEventListener('DOMContentLoaded', function() {
        const cards = document.querySelectorAll('.capsule-card');
        cards.forEach((card, index) => {
            card.style.opacity = '0';
            card.style.transform = 'translateY(30px)';
            card.style.transition = 'all 0.5s ease';
            
            setTimeout(() => {
                card.style.opacity = '1';
                card.style.transform = 'translateY(0)';
            }, index * 100);
        });
    });
    // Add this with your other JavaScript functions
let currentReportId = null;

function showReportModal(capsuleId) {
    currentReportId = capsuleId;
    document.getElementById('reportCapsuleId').value = capsuleId;
    document.getElementById('reportModal').classList.add('active');
    document.body.style.overflow = 'hidden';
}

function hideReportModal() {
    document.getElementById('reportModal').classList.remove('active');
    document.body.style.overflow = 'auto';
    currentReportId = null;
    // Reset form
    document.getElementById('reportForm').reset();
}

// Handle report form submission
document.getElementById('reportForm').addEventListener('submit', function(e) {
    e.preventDefault();
    const reasonType = document.querySelector('select[name="reason_type"]').value;
    if (!reasonType) {
        alert('Please select a reason for reporting.');
        return;
    }
    
    // Submit the form
    this.submit();
});

// Close modals when clicking outside
document.getElementById('reportModal').addEventListener('click', function(e) {
    if (e.target === this) {
        hideReportModal();
    }
});

// Close modals with Escape key
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        if (document.getElementById('reportModal').classList.contains('active')) {
            hideReportModal();
        }
    }
});
  </script>
  <!-- Report Modal -->
<div class="modal-overlay" id="reportModal">
  <div class="modal">
    <button class="close-modal" onclick="hideReportModal()">&times;</button>
    <div class="modal-header">
      <h3 class="modal-title">Report Content</h3>
      <p class="modal-message">Help us keep the community safe by reporting inappropriate content.</p>
    </div>
    <form method="POST" id="reportForm">
      <input type="hidden" name="capsule_id" id="reportCapsuleId">
      <div class="form-group">
        <label class="modal-label">Reason for Reporting</label>
        <select name="reason_type" class="modal-input" required>
          <option value="">Select a reason...</option>
          <option value="inappropriate_content">Inappropriate Content</option>
          <option value="spam">Spam or Scam</option>
          <option value="harassment">Harassment or Bullying</option>
          <option value="illegal_content">Illegal Content</option>
          <option value="other">Other</option>
        </select>
      </div>
      <div class="form-group">
        <label class="modal-label">Additional Details (Optional)</label>
        <textarea name="reason_details" class="modal-input" rows="4" placeholder="Please provide more details about your report..."></textarea>
      </div>
      <div class="modal-actions">
        <button type="button" class="modal-btn btn-cancel" onclick="hideReportModal()">Cancel</button>
        <button type="submit" class="modal-btn btn-confirm-report">
          <i class="fas fa-flag"></i> Submit Report
        </button>
      </div>
    </form>
  </div>
</div>

<style>
.btn-confirm-report {
  background: #ffbd59;
  color: #000;
  border: none;
}

.btn-confirm-report:hover {
  background: #ffcd56;
  transform: translateY(-2px);
}
</style>

</body>
</html>