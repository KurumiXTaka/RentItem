<?php
require_once 'config/config.php';

// Check authentication and role
requireAuth();
requireRole('petugas');

$user = getCurrentUser();
$error = '';
$success = '';

// Handle approval/rejection actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'approve_request') {
        $requestId = intval($_POST['request_id'] ?? 0);
        $notes = clean($_POST['notes'] ?? '');
        
        if ($requestId === 0) {
            $error = 'ID permintaan tidak valid';
        } else {
            try {
                $conn = getDBConnection();
                
                // Get request details
                $stmt = $conn->prepare("SELECT br.*, i.name as item_name, i.available_quantity FROM borrow_requests br JOIN items i ON br.item_id = i.id WHERE br.id = :id AND br.status = 'pending'");
                $stmt->bindParam(':id', $requestId);
                $stmt->execute();
                $request = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if (!$request) {
                    $error = 'Permintaan tidak ditemukan atau sudah diproses';
                } elseif ($request['available_quantity'] < $request['quantity_requested']) {
                    $error = 'Stok tidak mencukupi untuk menyetujui permintaan ini';
                } else {
                    // Update request status
                    $stmt = $conn->prepare("UPDATE borrow_requests SET status = 'approved', approved_by = :approved_by, approved_at = CURRENT_TIMESTAMP, notes = :notes WHERE id = :id");
                    $stmt->bindParam(':approved_by', $user['id']);
                    $stmt->bindParam(':notes', $notes);
                    $stmt->bindParam(':id', $requestId);
                    
                    if ($stmt->execute()) {
                        // Update item available quantity
                        $newQuantity = $request['available_quantity'] - $request['quantity_requested'];
                        $stmt = $conn->prepare("UPDATE items SET available_quantity = :available_quantity WHERE id = :id");
                        $stmt->bindParam(':available_quantity', $newQuantity);
                        $stmt->bindParam(':id', $request['item_id']);
                        $stmt->execute();
                        
                        // Notify user
                        notifyBorrowApproval($requestId, 'approved');
                        
                        logActivity($user['id'], 'approve_request', 'Approved borrow request for: ' . $request['item_name'], 'borrow_requests', $requestId);
                        
                        setFlashMessage('success', 'Permintaan peminjaman berhasil disetujui');
                        redirect('approve_requests.php');
                    } else {
                        $error = 'Gagal menyetujui permintaan';
                    }
                }
            } catch(PDOException $e) {
                $error = 'Error: ' . $e->getMessage();
            }
        }
    } elseif ($action === 'reject_request') {
        $requestId = intval($_POST['request_id'] ?? 0);
        $rejectionReason = clean($_POST['rejection_reason'] ?? '');
        
        if ($requestId === 0) {
            $error = 'ID permintaan tidak valid';
        } elseif (empty($rejectionReason)) {
            $error = 'Alasan penolakan harus diisi';
        } else {
            try {
                $conn = getDBConnection();
                
                // Get request details
                $stmt = $conn->prepare("SELECT br.*, i.name as item_name FROM borrow_requests br JOIN items i ON br.item_id = i.id WHERE br.id = :id AND br.status = 'pending'");
                $stmt->bindParam(':id', $requestId);
                $stmt->execute();
                $request = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if (!$request) {
                    $error = 'Permintaan tidak ditemukan atau sudah diproses';
                } else {
                    // Update request status
                    $stmt = $conn->prepare("UPDATE borrow_requests SET status = 'rejected', approved_by = :approved_by, approved_at = CURRENT_TIMESTAMP, rejection_reason = :rejection_reason WHERE id = :id");
                    $stmt->bindParam(':approved_by', $user['id']);
                    $stmt->bindParam(':rejection_reason', $rejectionReason);
                    $stmt->bindParam(':id', $requestId);
                    
                    if ($stmt->execute()) {
                        // Notify user
                        notifyBorrowApproval($requestId, 'rejected', $rejectionReason);
                        
                        logActivity($user['id'], 'reject_request', 'Rejected borrow request for: ' . $request['item_name'], 'borrow_requests', $requestId);
                        
                        setFlashMessage('success', 'Permintaan peminjaman berhasil ditolak');
                        redirect('approve_requests.php');
                    } else {
                        $error = 'Gagal menolak permintaan';
                    }
                }
            } catch(PDOException $e) {
                $error = 'Error: ' . $e->getMessage();
            }
        }
    }
}

// Get pending requests
try {
    $conn = getDBConnection();
    
    // Get requests with pagination
    $page = intval($_GET['page'] ?? 1);
    $status = clean($_GET['status'] ?? 'pending');
    
    $whereClause = "WHERE 1=1";
    $params = [];
    
    if (!empty($status)) {
        $whereClause .= " AND br.status = :status";
        $params[':status'] = $status;
    }
    
    // Count total requests
    $countSql = "SELECT COUNT(*) as total FROM borrow_requests br $whereClause";
    $stmt = $conn->prepare($countSql);
    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value);
    }
    $stmt->execute();
    $totalRequests = $stmt->fetch(PDO::FETCH_ASSOC)['total'];
    
    $pagination = getPagination($totalRequests, BORROWS_PER_PAGE, $page);
    
    // Get requests
    $sql = "SELECT br.*, u.full_name as user_name, u.email as user_email, u.phone as user_phone, 
                   i.name as item_name, i.image as item_image, i.available_quantity, c.name as category_name,
                   approver.full_name as approver_name
            FROM borrow_requests br 
            JOIN users u ON br.user_id = u.id 
            JOIN items i ON br.item_id = i.id 
            LEFT JOIN categories c ON i.category_id = c.id
            LEFT JOIN users approver ON br.approved_by = approver.id
            $whereClause 
            ORDER BY br.created_at DESC 
            LIMIT :offset, :limit";
    $stmt = $conn->prepare($sql);
    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value);
    }
    $stmt->bindValue(':offset', $pagination['offset'], PDO::PARAM_INT);
    $stmt->bindValue(':limit', $pagination['items_per_page'], PDO::PARAM_INT);
    $stmt->execute();
    $borrowRequests = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get statistics
    $stmt = $conn->prepare("SELECT 
        (SELECT COUNT(*) FROM borrow_requests WHERE status = 'pending') as pending_count,
        (SELECT COUNT(*) FROM borrow_requests WHERE status = 'approved') as approved_count,
        (SELECT COUNT(*) FROM borrow_requests WHERE status = 'rejected') as rejected_count,
        (SELECT COUNT(*) FROM borrow_requests WHERE status = 'overdue') as overdue_count");
    $stmt->execute();
    $stats = $stmt->fetch(PDO::FETCH_ASSOC);
    
} catch(PDOException $e) {
    $borrowRequests = [];
    $stats = [];
    $pagination = getPagination(0, BORROWS_PER_PAGE, 1);
    $error = 'Error loading data: ' . $e->getMessage();
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Persetujuan Peminjaman - <?php echo APP_NAME; ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="assets/css/components.css">
    <script>
        tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    colors: {
                        gray: {
                            900: '#111827',
                            800: '#1f2937',
                            700: '#374151',
                            600: '#4b5563',
                            500: '#6b7280',
                            400: '#9ca3af',
                            300: '#d1d5db',
                        }
                    }
                }
            }
        }
    </script>
</head>
<body class="bg-gray-900">
    <?php include 'includes/header.php'; ?>
    <?php include 'includes/sidebar.php'; ?>

    <!-- Main Content -->
    <main class="main-content flex-1 overflow-y-auto">
        <div class="py-6">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="mb-6">
                    <h2 class="text-2xl font-bold text-gray-100">Persetujuan Peminjaman</h2>
                    <p class="mt-1 text-gray-400">Kelola permintaan peminjaman barang</p>
                </div>

                <!-- Flash Messages -->
                <?php 
                $flashTypes = ['success', 'error', 'warning', 'info'];
                foreach ($flashTypes as $type):
                    $message = getFlashMessage($type);
                    if ($message):
                ?>
                    <div class="notification notification-<?php echo $type; ?> mb-6">
                        <?php echo htmlspecialchars($message); ?>
                    </div>
                <?php 
                    endif;
                endforeach;
                ?>

                <!-- Statistics Cards -->
                <?php if (!empty($stats)): ?>
                    <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-6">
                        <div class="card p-6">
                            <div class="flex items-center">
                                <div class="flex-shrink-0">
                                    <div class="w-8 h-8 bg-yellow-600 rounded-full flex items-center justify-center">
                                        <svg class="w-5 h-5 text-white" fill="currentColor" viewBox="0 0 20 20">
                                            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm1-12a1 1 0 10-2 0v4a1 1 0 00.293.707l2.828 2.829a1 1 0 101.415-1.415L11 9.586V6z" clip-rule="evenodd"></path>
                                        </svg>
                                    </div>
                                </div>
                                <div class="ml-5 w-0 flex-1">
                                    <dl>
                                        <dt class="text-sm font-medium text-gray-400 truncate">Pending</dt>
                                        <dd class="text-lg font-medium text-gray-100"><?php echo number_format($stats['pending_count']); ?></dd>
                                    </dl>
                                </div>
                            </div>
                        </div>
                        
                        <div class="card p-6">
                            <div class="flex items-center">
                                <div class="flex-shrink-0">
                                    <div class="w-8 h-8 bg-green-600 rounded-full flex items-center justify-center">
                                        <svg class="w-5 h-5 text-white" fill="currentColor" viewBox="0 0 20 20">
                                            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"></path>
                                        </svg>
                                    </div>
                                </div>
                                <div class="ml-5 w-0 flex-1">
                                    <dl>
                                        <dt class="text-sm font-medium text-gray-400 truncate">Disetujui</dt>
                                        <dd class="text-lg font-medium text-gray-100"><?php echo number_format($stats['approved_count']); ?></dd>
                                    </dl>
                                </div>
                            </div>
                        </div>
                        
                        <div class="card p-6">
                            <div class="flex items-center">
                                <div class="flex-shrink-0">
                                    <div class="w-8 h-8 bg-red-600 rounded-full flex items-center justify-center">
                                        <svg class="w-5 h-5 text-white" fill="currentColor" viewBox="0 0 20 20">
                                            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"></path>
                                        </svg>
                                    </div>
                                </div>
                                <div class="ml-5 w-0 flex-1">
                                    <dl>
                                        <dt class="text-sm font-medium text-gray-400 truncate">Ditolak</dt>
                                        <dd class="text-lg font-medium text-gray-100"><?php echo number_format($stats['rejected_count']); ?></dd>
                                    </dl>
                                </div>
                            </div>
                        </div>
                        
                        <div class="card p-6">
                            <div class="flex items-center">
                                <div class="flex-shrink-0">
                                    <div class="w-8 h-8 bg-orange-600 rounded-full flex items-center justify-center">
                                        <svg class="w-5 h-5 text-white" fill="currentColor" viewBox="0 0 20 20">
                                            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"></path>
                                        </svg>
                                    </div>
                                </div>
                                <div class="ml-5 w-0 flex-1">
                                    <dl>
                                        <dt class="text-sm font-medium text-gray-400 truncate">Terlambat</dt>
                                        <dd class="text-lg font-medium text-gray-100"><?php echo number_format($stats['overdue_count']); ?></dd>
                                    </dl>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Status Filter -->
                <div class="card p-6 mb-6">
                    <form method="GET" class="flex flex-wrap gap-4">
                        <div>
                            <label class="form-label">Filter Status</label>
                            <select name="status" class="form-input" onchange="this.form.submit()">
                                <option value="">Semua Status</option>
                                <option value="pending" <?php echo $status === 'pending' ? 'selected' : ''; ?>>Pending</option>
                                <option value="approved" <?php echo $status === 'approved' ? 'selected' : ''; ?>>Disetujui</option>
                                <option value="rejected" <?php echo $status === 'rejected' ? 'selected' : ''; ?>>Ditolak</option>
                                <option value="overdue" <?php echo $status === 'overdue' ? 'selected' : ''; ?>>Terlambat</option>
                            </select>
                        </div>
                    </form>
                </div>

                <!-- Requests Table -->
                <div class="card">
                    <div class="overflow-x-auto">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Peminjam</th>
                                    <th>Barang</th>
                                    <th>Jumlah</th>
                                    <th>Tanggal Pinjam</th>
                                    <th>Tanggal Kembali</th>
                                    <th>Status</th>
                                    <th>Catatan</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($borrowRequests)): ?>
                                    <?php foreach ($borrowRequests as $request): ?>
                                        <tr>
                                            <td>
                                                <div>
                                                    <div class="text-sm font-medium text-gray-100">
                                                        <?php echo htmlspecialchars($request['user_name']); ?>
                                                    </div>
                                                    <div class="text-sm text-gray-400">
                                                        <?php echo htmlspecialchars($request['user_email']); ?>
                                                    </div>
                                                    <?php if ($request['user_phone']): ?>
                                                        <div class="text-sm text-gray-400">
                                                            <?php echo htmlspecialchars($request['user_phone']); ?>
                                                        </div>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                            <td>
                                                <div class="flex items-center">
                                                    <?php if ($request['item_image']): ?>
                                                        <img src="uploads/items/<?php echo htmlspecialchars($request['item_image']); ?>" 
                                                             alt="<?php echo htmlspecialchars($request['item_name']); ?>"
                                                             class="w-12 h-12 object-cover rounded mr-3">
                                                    <?php else: ?>
                                                        <div class="w-12 h-12 bg-gray-700 rounded flex items-center justify-center mr-3">
                                                            <svg class="w-6 h-6 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                                                            </svg>
                                                        </div>
                                                    <?php endif; ?>
                                                    <div>
                                                        <div class="text-sm font-medium text-gray-100">
                                                            <?php echo htmlspecialchars($request['item_name']); ?>
                                                        </div>
                                                        <div class="text-sm text-gray-400">
                                                            Stok tersedia: <?php echo $request['available_quantity']; ?>
                                                        </div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="text-gray-300"><?php echo $request['quantity_requested']; ?></td>
                                            <td class="text-gray-300"><?php echo formatDate($request['borrow_start_date']); ?></td>
                                            <td class="text-gray-300"><?php echo formatDate($request['borrow_end_date']); ?></td>
                                            <td>
                                                <span class="status-badge status-<?php echo $request['status']; ?>">
                                                    <?php 
                                                    $statuses = [
                                                        'pending' => 'Pending',
                                                        'approved' => 'Disetujui',
                                                        'rejected' => 'Ditolak',
                                                        'returned' => 'Dikembalikan',
                                                        'overdue' => 'Terlambat'
                                                    ];
                                                    echo $statuses[$request['status']] ?? $request['status'];
                                                    ?>
                                                </span>
                                            </td>
                                            <td class="text-gray-300">
                                                <?php 
                                                if ($request['purpose']) {
                                                    echo '<strong>Tujuan:</strong> ' . htmlspecialchars($request['purpose']) . '<br>';
                                                }
                                                if ($request['rejection_reason']) {
                                                    echo '<strong>Alasan Tolak:</strong> ' . htmlspecialchars($request['rejection_reason']);
                                                }
                                                if ($request['notes']) {
                                                    echo '<strong>Catatan:</strong> ' . htmlspecialchars($request['notes']);
                                                }
                                                if ($request['approver_name']) {
                                                    echo '<br><small>Oleh: ' . htmlspecialchars($request['approver_name']) . '</small>';
                                                }
                                                ?>
                                            </td>
                                            <td>
                                                <div class="flex space-x-2">
                                                    <?php if ($request['status'] === 'pending'): ?>
                                                        <button onclick="approveRequest(<?php echo $request['id']; ?>)" 
                                                                class="text-green-400 hover:text-green-300"
                                                                title="Setujui">
                                                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                                                            </svg>
                                                        </button>
                                                        <button onclick="rejectRequest(<?php echo $request['id']; ?>)" 
                                                                class="text-red-400 hover:text-red-300"
                                                                title="Tolak">
                                                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                                                            </svg>
                                                        </button>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="8" class="text-center text-gray-400 py-8">
                                            Tidak ada permintaan peminjaman yang ditemukan
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Pagination -->
                    <?php if ($pagination['total_pages'] > 1): ?>
                        <div class="px-6 py-4 border-t border-gray-700">
                            <div class="flex items-center justify-between">
                                <div class="text-sm text-gray-400">
                                    Menampilkan <?php echo ($pagination['offset'] + 1) . ' - ' . min($pagination['offset'] + $pagination['items_per_page'], $pagination['total_items']); ?> 
                                    dari <?php echo $pagination['total_items']; ?> permintaan
                                </div>
                                <div class="flex space-x-2">
                                    <?php if ($pagination['has_prev']): ?>
                                        <a href="?page=<?php echo $pagination['prev_page']; ?>&status=<?php echo urlencode($status); ?>" 
                                           class="btn btn-outline">Previous</a>
                                    <?php endif; ?>
                                    
                                    <?php if ($pagination['has_next']): ?>
                                        <a href="?page=<?php echo $pagination['next_page']; ?>&status=<?php echo urlencode($status); ?>" 
                                           class="btn btn-outline">Next</a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </main>

    <!-- Approve Modal -->
    <div id="approveModal" class="fixed inset-0 bg-gray-900 bg-opacity-50 hidden overflow-y-auto h-full w-full z-50">
        <div class="relative top-20 mx-auto p-5 border w-96 shadow-lg rounded-lg bg-gray-800">
            <div class="mt-3">
                <h3 class="text-lg font-medium text-gray-100 mb-4">Setujui Permintaan</h3>
                <form id="approveForm" method="POST">
                    <input type="hidden" name="action" value="approve_request">
                    <input type="hidden" name="request_id" id="approveRequestId">
                    <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                    
                    <div class="space-y-4">
                        <div>
                            <label class="form-label">Catatan (Opsional)</label>
                            <textarea name="notes" rows="3" class="form-input" placeholder="Tambahkan catatan untuk peminjam..."></textarea>
                        </div>
                    </div>
                    
                    <div class="flex justify-end space-x-3 mt-6">
                        <button type="button" onclick="closeApproveModal()" class="btn btn-outline">
                            Batal
                        </button>
                        <button type="submit" class="btn btn-success">
                            Setujui
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Reject Modal -->
    <div id="rejectModal" class="fixed inset-0 bg-gray-900 bg-opacity-50 hidden overflow-y-auto h-full w-full z-50">
        <div class="relative top-20 mx-auto p-5 border w-96 shadow-lg rounded-lg bg-gray-800">
            <div class="mt-3">
                <h3 class="text-lg font-medium text-gray-100 mb-4">Tolak Permintaan</h3>
                <form id="rejectForm" method="POST">
                    <input type="hidden" name="action" value="reject_request">
                    <input type="hidden" name="request_id" id="rejectRequestId">
                    <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                    
                    <div class="space-y-4">
                        <div>
                            <label class="form-label">Alasan Penolakan *</label>
                            <textarea name="rejection_reason" rows="3" required class="form-input" placeholder="Jelaskan alasan penolakan..."></textarea>
                        </div>
                    </div>
                    
                    <div class="flex justify-end space-x-3 mt-6">
                        <button type="button" onclick="closeRejectModal()" class="btn btn-outline">
                            Batal
                        </button>
                        <button type="submit" class="btn btn-danger">
                            Tolak
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        // Modal functions
        const approveModal = document.getElementById('approveModal');
        const rejectModal = document.getElementById('rejectModal');
        const approveForm = document.getElementById('approveForm');
        const rejectForm = document.getElementById('rejectForm');
        
        function approveRequest(id) {
            document.getElementById('approveRequestId').value = id;
            approveModal.classList.remove('hidden');
        }
        
        function rejectRequest(id) {
            document.getElementById('rejectRequestId').value = id;
            rejectModal.classList.remove('hidden');
        }
        
        function closeApproveModal() {
            approveModal.classList.add('hidden');
            approveForm.reset();
        }
        
        function closeRejectModal() {
            rejectModal.classList.add('hidden');
            rejectForm.reset();
        }
        
        // Close modals when clicking outside
        approveModal.addEventListener('click', (e) => {
            if (e.target === approveModal) {
                closeApproveModal();
            }
        });
        
        rejectModal.addEventListener('click', (e) => {
            if (e.target === rejectModal) {
                closeRejectModal();
            }
        });
        
        // Auto-hide flash messages
        setTimeout(() => {
            const notifications = document.querySelectorAll('.notification');
            notifications.forEach(notification => {
                notification.style.transition = 'opacity 0.5s';
                notification.style.opacity = '0';
                setTimeout(() => notification.remove(), 500);
            });
        }, 5000);
    </script>
</body>
</html>
