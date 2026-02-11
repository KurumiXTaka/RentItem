<?php
// Notification functions

// Create notification
function createNotification($userId, $title, $message, $type = 'info', $relatedId = null, $relatedType = null) {
    try {
        $conn = getDBConnection();
        $stmt = $conn->prepare("INSERT INTO notifications (user_id, title, message, type, related_id, related_type) VALUES (:user_id, :title, :message, :type, :related_id, :related_type)");
        
        $stmt->bindParam(':user_id', $userId);
        $stmt->bindParam(':title', $title);
        $stmt->bindParam(':message', $message);
        $stmt->bindParam(':type', $type);
        $stmt->bindParam(':related_id', $relatedId);
        $stmt->bindParam(':related_type', $relatedType);
        
        return $stmt->execute();
        
    } catch(PDOException $e) {
        error_log("Notification error: " . $e->getMessage());
        return false;
    }
}

// Get notifications for user
function getNotifications($userId, $limit = 10, $unreadOnly = false) {
    try {
        $conn = getDBConnection();
        
        $sql = "SELECT * FROM notifications WHERE user_id = :user_id";
        if ($unreadOnly) {
            $sql .= " AND is_read = FALSE";
        }
        $sql .= " ORDER BY created_at DESC LIMIT :limit";
        
        $stmt = $conn->prepare($sql);
        $stmt->bindParam(':user_id', $userId);
        $stmt->bindParam(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
        
    } catch(PDOException $e) {
        error_log("Get notifications error: " . $e->getMessage());
        return [];
    }
}

// Mark notification as read
function markNotificationAsRead($notificationId, $userId) {
    try {
        $conn = getDBConnection();
        $stmt = $conn->prepare("UPDATE notifications SET is_read = TRUE WHERE id = :id AND user_id = :user_id");
        
        $stmt->bindParam(':id', $notificationId);
        $stmt->bindParam(':user_id', $userId);
        
        return $stmt->execute();
        
    } catch(PDOException $e) {
        error_log("Mark notification error: " . $e->getMessage());
        return false;
    }
}

// Mark all notifications as read
function markAllNotificationsAsRead($userId) {
    try {
        $conn = getDBConnection();
        $stmt = $conn->prepare("UPDATE notifications SET is_read = TRUE WHERE user_id = :user_id AND is_read = FALSE");
        
        $stmt->bindParam(':user_id', $userId);
        
        return $stmt->execute();
        
    } catch(PDOException $e) {
        error_log("Mark all notifications error: " . $e->getMessage());
        return false;
    }
}

// Delete notification
function deleteNotification($notificationId, $userId) {
    try {
        $conn = getDBConnection();
        $stmt = $conn->prepare("DELETE FROM notifications WHERE id = :id AND user_id = :user_id");
        
        $stmt->bindParam(':id', $notificationId);
        $stmt->bindParam(':user_id', $userId);
        
        return $stmt->execute();
        
    } catch(PDOException $e) {
        error_log("Delete notification error: " . $e->getMessage());
        return false;
    }
}

// Borrow request notifications
function notifyBorrowRequest($borrowRequestId) {
    try {
        $conn = getDBConnection();
        
        // Get borrow request details
        $stmt = $conn->prepare("SELECT br.*, u.full_name, i.name as item_name FROM borrow_requests br JOIN users u ON br.user_id = u.id JOIN items i ON br.item_id = i.id WHERE br.id = :id");
        $stmt->bindParam(':id', $borrowRequestId);
        $stmt->execute();
        
        $request = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$request) return false;
        
        // Notify all petugas about new request
        $stmt = $conn->prepare("SELECT id FROM users WHERE role = 'petugas' AND is_active = TRUE");
        $stmt->execute();
        $petugasList = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($petugasList as $petugas) {
            $title = "Permintaan Peminjaman Baru";
            $message = "{$request['full_name']} ingin meminjam {$request['item_name']} dari " . formatDate($request['borrow_start_date']) . " hingga " . formatDate($request['borrow_end_date']);
            createNotification($petugas['id'], $title, $message, 'info', $borrowRequestId, 'borrow_request');
        }
        
        return true;
        
    } catch(PDOException $e) {
        error_log("Notify borrow request error: " . $e->getMessage());
        return false;
    }
}

// Borrow approval notifications
function notifyBorrowApproval($borrowRequestId, $status, $rejectionReason = null) {
    try {
        $conn = getDBConnection();
        
        // Get borrow request details
        $stmt = $conn->prepare("SELECT br.*, u.full_name, i.name as item_name FROM borrow_requests br JOIN users u ON br.user_id = u.id JOIN items i ON br.item_id = i.id WHERE br.id = :id");
        $stmt->bindParam(':id', $borrowRequestId);
        $stmt->execute();
        
        $request = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$request) return false;
        
        if ($status === 'approved') {
            $title = "Peminjaman Disetujui";
            $message = "Permintaan peminjaman {$request['item_name']} Anda telah disetujui. Silakan ambil barang pada " . formatDate($request['borrow_start_date']);
            $type = 'success';
        } else {
            $title = "Peminjaman Ditolak";
            $message = "Permintaan peminjaman {$request['item_name']} Anda ditolak.";
            if ($rejectionReason) {
                $message .= " Alasan: " . $rejectionReason;
            }
            $type = 'error';
        }
        
        createNotification($request['user_id'], $title, $message, $type, $borrowRequestId, 'borrow_request');
        
        return true;
        
    } catch(PDOException $e) {
        error_log("Notify borrow approval error: " . $e->getMessage());
        return false;
    }
}

// Overdue notifications
function notifyOverdueReturns() {
    try {
        $conn = getDBConnection();
        
        // Get overdue borrow requests
        $stmt = $conn->prepare("SELECT br.*, u.full_name, i.name as item_name FROM borrow_requests br JOIN users u ON br.user_id = u.id JOIN items i ON br.item_id = i.id WHERE br.status = 'approved' AND br.borrow_end_date < CURDATE()");
        $stmt->execute();
        
        $overdueList = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($overdueList as $overdue) {
            $daysLate = daysBetween(date('Y-m-d'), $overdue['borrow_end_date']);
            $fine = calculateFine($overdue['borrow_end_date']);
            
            $title = "Peminjaman Terlambat";
            $message = "Peminjaman {$overdue['item_name']} Anda terlambat {$daysLate} hari. Denda: Rp " . number_format($fine, 0, ',', '.');
            
            createNotification($overdue['user_id'], $title, $message, 'warning', $overdue['id'], 'borrow_request');
        }
        
        return true;
        
    } catch(PDOException $e) {
        error_log("Notify overdue error: " . $e->getMessage());
        return false;
    }
}

// Return notification
function notifyReturn($borrowRequestId) {
    try {
        $conn = getDBConnection();
        
        // Get borrow request details
        $stmt = $conn->prepare("SELECT br.*, u.full_name, i.name as item_name FROM borrow_requests br JOIN users u ON br.user_id = u.id JOIN items i ON br.item_id = i.id WHERE br.id = :id");
        $stmt->bindParam(':id', $borrowRequestId);
        $stmt->execute();
        
        $request = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$request) return false;
        
        $title = "Barang Dikembalikan";
        $message = "Terima kasih! {$request['item_name']} telah dikembalikan.";
        
        createNotification($request['user_id'], $title, $message, 'success', $borrowRequestId, 'borrow_request');
        
        return true;
        
    } catch(PDOException $e) {
        error_log("Notify return error: " . $e->getMessage());
        return false;
    }
}
?>
