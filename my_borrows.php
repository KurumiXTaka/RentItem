<?php
require_once 'config/config.php';

// Check authentication and role
requireAuth();
requireRole('peminjam');

$user = getCurrentUser();
$error = '';
$success = '';

// Handle borrow request submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'borrow_item') {
        $itemId = intval($_POST['item_id'] ?? 0);
        $quantity = intval($_POST['quantity'] ?? 1);
        $borrowStartDate = $_POST['borrow_start_date'] ?? '';
        $borrowEndDate = $_POST['borrow_end_date'] ?? '';
        $purpose = clean($_POST['purpose'] ?? '');
        
        if ($itemId === 0 || empty($borrowStartDate) || empty($borrowEndDate)) {
            $error = 'Data tidak lengkap';
        } elseif (!validateDate($borrowStartDate) || !validateDate($borrowEndDate)) {
            $error = 'Format tanggal tidak valid';
        } elseif (strtotime($borrowStartDate) >= strtotime($borrowEndDate)) {
            $error = 'Tanggal mulai harus sebelum tanggal selesai';
        } elseif (strtotime($borrowStartDate) < strtotime(date('Y-m-d'))) {
            $error = 'Tanggal mulai tidak boleh di masa lalu';
        } else {
            try {
                $conn = getDBConnection();
                
                // Check item availability
                $stmt = $conn->prepare("SELECT * FROM items WHERE id = :id AND is_active = TRUE");
                $stmt->bindParam(':id', $itemId);
                $stmt->execute();
                $item = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if (!$item) {
                    $error = 'Barang tidak ditemukan';
                } elseif ($item['available_quantity'] < $quantity) {
                    $error = 'Stok tidak mencukupi';
                } else {
                    // Check if user has pending or active borrow for this item
                    $stmt = $conn->prepare("SELECT COUNT(*) as count FROM borrow_requests WHERE user_id = :user_id AND item_id = :item_id AND status IN ('pending', 'approved', 'overdue')");
                    $stmt->bindParam(':user_id', $user['id']);
                    $stmt->bindParam(':item_id', $itemId);
                    $stmt->execute();
                    $existingBorrow = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
                    
                    if ($existingBorrow > 0) {
                        $error = 'Anda sudah memiliki peminjaman aktif untuk barang ini';
                    } else {
                        // Create borrow request
                        $stmt = $conn->prepare("INSERT INTO borrow_requests (user_id, item_id, quantity_requested, borrow_start_date, borrow_end_date, purpose) VALUES (:user_id, :item_id, :quantity_requested, :borrow_start_date, :borrow_end_date, :purpose)");
                        
                        $stmt->bindParam(':user_id', $user['id']);
                        $stmt->bindParam(':item_id', $itemId);
                        $stmt->bindParam(':quantity_requested', $quantity);
                        $stmt->bindParam(':borrow_start_date', $borrowStartDate);
                        $stmt->bindParam(':borrow_end_date', $borrowEndDate);
                        $stmt->bindParam(':purpose', $purpose);
                        
                        if ($stmt->execute()) {
                            $borrowRequestId = $conn->lastInsertId();
                            
                            // Create notification for petugas
                            notifyBorrowRequest($borrowRequestId);
                            
                            logActivity($user['id'], 'borrow_request', 'Requested borrow for item: ' . $item['name'], 'borrow_requests', $borrowRequestId);
                            
                            setFlashMessage('success', 'Permintaan peminjaman berhasil diajukan');
                            redirect('my_borrows.php');
                        } else {
                            $error = 'Gagal mengajukan permintaan';
                        }
                    }
                }
            } catch(PDOException $e) {
                $error = 'Error: ' . $e->getMessage();
            }
        }
    } elseif ($action === 'return_item') {
        $borrowRequestId = intval($_POST['borrow_request_id'] ?? 0);
        
        if ($borrowRequestId === 0) {
            $error = 'ID peminjaman tidak valid';
        } else {
            try {
                $conn = getDBConnection();
                
                // Get borrow request details
                $stmt = $conn->prepare("SELECT br.*, i.name as item_name FROM borrow_requests br JOIN items i ON br.item_id = i.id WHERE br.id = :id AND br.user_id = :user_id AND br.status = 'approved'");
                $stmt->bindParam(':id', $borrowRequestId);
                $stmt->bindParam(':user_id', $user['id']);
                $stmt->execute();
                $borrowRequest = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if (!$borrowRequest) {
                    $error = 'Data peminjaman tidak ditemukan atau tidak dapat dikembalikan';
                } else {
                    // Calculate fine if overdue
                    $fineAmount = 0;
                    $returnDate = date('Y-m-d');
                    
                    if (strtotime($returnDate) > strtotime($borrowRequest['borrow_end_date'])) {
                        $fineAmount = calculateFine($borrowRequest['borrow_end_date']);
                    }
                    
                    // Create return record
                    $stmt = $conn->prepare("INSERT INTO borrow_returns (borrow_request_id, return_date, actual_return_date, condition_returned, fine_amount, processed_by) VALUES (:borrow_request_id, :return_date, :actual_return_date, 'baik', :fine_amount, :processed_by)");
                    $stmt->bindParam(':borrow_request_id', $borrowRequestId);
                    $stmt->bindParam(':return_date', $borrowRequest['borrow_end_date']);
                    $stmt->bindParam(':actual_return_date', $returnDate);
                    $stmt->bindParam(':fine_amount', $fineAmount);
                    $stmt->bindParam(':processed_by', $user['id']);
                    
                    if ($stmt->execute()) {
                        // Update borrow request status
                        $stmt = $conn->prepare("UPDATE borrow_requests SET status = 'returned', updated_at = NOW() WHERE id = :id");
                        $stmt->bindParam(':id', $borrowRequestId);
                        $stmt->execute();
                        
                        // Update item quantity
                        $stmt = $conn->prepare("UPDATE items SET available_quantity = available_quantity + :quantity WHERE id = :id");
                        $stmt->bindParam(':quantity', $borrowRequest['quantity_requested']);
                        $stmt->bindParam(':id', $borrowRequest['item_id']);
                        $stmt->execute();
                        
                        logActivity($user['id'], 'return_item', 'Returned item: ' . $borrowRequest['item_name'], 'borrow_requests', $borrowRequestId);
                        
                        if ($fineAmount > 0) {
                            setFlashMessage('warning', 'Barang berhasil dikembalikan. Anda memiliki denda sebesar Rp ' . number_format($fineAmount, 0, ',', '.') . ' karena terlambat ' . daysBetween($returnDate, $borrowRequest['borrow_end_date']) . ' hari.');
                        } else {
                            setFlashMessage('success', 'Barang berhasil dikembalikan');
                        }
                        
                        redirect('my_borrows.php');
                    } else {
                        $error = 'Gagal mengembalikan barang';
                    }
                }
            } catch(PDOException $e) {
                $error = 'Error: ' . $e->getMessage();
            }
        }
    } elseif ($action === 'cancel_request') {
        $borrowRequestId = intval($_POST['borrow_request_id'] ?? 0);
        
        if ($borrowRequestId === 0) {
            $error = 'ID peminjaman tidak valid';
        } else {
            try {
                $conn = getDBConnection();
                
                // Get borrow request details
                $stmt = $conn->prepare("SELECT br.*, i.name as item_name FROM borrow_requests br JOIN items i ON br.item_id = i.id WHERE br.id = :id AND br.user_id = :user_id AND br.status = 'pending'");
                $stmt->bindParam(':id', $borrowRequestId);
                $stmt->bindParam(':user_id', $user['id']);
                $stmt->execute();
                $borrowRequest = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if (!$borrowRequest) {
                    $error = 'Data peminjaman tidak ditemukan atau tidak dapat dibatalkan';
                } else {
                    // Update borrow request status
                    $stmt = $conn->prepare("UPDATE borrow_requests SET status = 'rejected', rejection_reason = 'Dibatalkan oleh peminjam', updated_at = NOW() WHERE id = :id");
                    $stmt->bindParam(':id', $borrowRequestId);
                    
                    if ($stmt->execute()) {
                        logActivity($user['id'], 'cancel_request', 'Cancelled borrow request for item: ' . $borrowRequest['item_name'], 'borrow_requests', $borrowRequestId);
                        setFlashMessage('success', 'Permintaan peminjaman berhasil dibatalkan');
                        redirect('my_borrows.php');
                    } else {
                        $error = 'Gagal membatalkan permintaan';
                    }
                }
            } catch(PDOException $e) {
                $error = 'Error: ' . $e->getMessage();
            }
        }
    }
}

// Get user's borrow requests
try {
    $conn = getDBConnection();
    
    // Get borrow requests with pagination
    $page = intval($_GET['page'] ?? 1);
    $status = clean($_GET['status'] ?? '');
    
    $whereClause = "WHERE br.user_id = :user_id";
    $params = [':user_id' => $user['id']];
    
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
    $sql = "SELECT br.*, i.name as item_name, i.image as item_image, c.name as category_name 
            FROM borrow_requests br 
            JOIN items i ON br.item_id = i.id 
            LEFT JOIN categories c ON i.category_id = c.id 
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
    
    // Get available items for borrowing
    $stmt = $conn->prepare("SELECT i.*, c.name as category_name FROM items i LEFT JOIN categories c ON i.category_id = c.id WHERE i.is_active = TRUE AND i.available_quantity > 0 ORDER BY i.created_at DESC");
    $stmt->execute();
    $availableItems = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
} catch(PDOException $e) {
    $borrowRequests = [];
    $availableItems = [];
    $pagination = getPagination(0, BORROWS_PER_PAGE, 1);
    $error = 'Error loading data: ' . $e->getMessage();
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Barang Pinjaman - <?php echo APP_NAME; ?></title>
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
                <div class="flex justify-between items-center mb-6">
                    <h2 class="text-2xl font-bold text-gray-100">Barang Pinjaman</h2>
                    <button id="borrowItemBtn" class="btn btn-primary">
                        <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
                        </svg>
                        Ajukan Peminjaman
                    </button>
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
                                <option value="returned" <?php echo $status === 'returned' ? 'selected' : ''; ?>>Dikembalikan</option>
                                <option value="overdue" <?php echo $status === 'overdue' ? 'selected' : ''; ?>>Terlambat</option>
                            </select>
                        </div>
                    </form>
                </div>

                <!-- Borrow Requests Table -->
                <div class="card">
                    <div class="overflow-x-auto">
                        <table class="table">
                            <thead>
                                <tr>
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
                                                            <?php echo htmlspecialchars($request['category_name'] ?? '-'); ?>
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
                                                if ($request['status'] === 'rejected' && $request['rejection_reason']) {
                                                    echo htmlspecialchars($request['rejection_reason']);
                                                } elseif ($request['status'] === 'approved' && strtotime($request['borrow_end_date']) < time()) {
                                                    $daysLate = daysBetween(date('Y-m-d'), $request['borrow_end_date']);
                                                    $fine = calculateFine($request['borrow_end_date']);
                                                    echo "Terlambat {$daysLate} hari<br>Denda: Rp " . number_format($fine, 0, ',', '.');
                                                    echo "<br><a href='pay_fine.php' class='text-blue-400 hover:text-blue-300 text-sm'>Bayar Denda</a>";
                                                } else {
                                                    echo htmlspecialchars($request['notes'] ?? '-');
                                                }
                                                ?>
                                            </td>
                                            <td>
                                                <div class="flex space-x-2">
                                                    <?php if ($request['status'] === 'approved'): ?>
                                                        <button onclick="returnItem(<?php echo $request['id']; ?>)" 
                                                                class="btn btn-success btn-sm text-xs px-3 py-1">
                                                            <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                                            </svg>
                                                            Kembalikan
                                                        </button>
                                                    <?php endif; ?>
                                                    <?php if ($request['status'] === 'pending'): ?>
                                                        <button onclick="cancelRequest(<?php echo $request['id']; ?>)" 
                                                                class="text-red-400 hover:text-red-300"
                                                                title="Batalkan Permintaan">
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
                                        <td colspan="7" class="text-center text-gray-400 py-8">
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

    <!-- Borrow Item Modal -->
    <div id="borrowModal" class="fixed inset-0 bg-gray-900 bg-opacity-50 hidden overflow-y-auto h-full w-full z-50">
        <div class="relative top-20 mx-auto p-5 border w-96 shadow-lg rounded-lg bg-gray-800">
            <div class="mt-3">
                <h3 class="text-lg font-medium text-gray-100 mb-4">Ajukan Peminjaman</h3>
                <form id="borrowForm" method="POST">
                    <input type="hidden" name="action" value="borrow_item">
                    <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                    
                    <div class="space-y-4">
                        <div>
                            <label class="form-label">Pilih Barang *</label>
                            <select name="item_id" id="itemSelect" required class="form-input" onchange="updateMaxQuantity()">
                                <option value="">Pilih Barang</option>
                                <?php foreach ($availableItems as $item): ?>
                                    <option value="<?php echo $item['id']; ?>" data-quantity="<?php echo $item['available_quantity']; ?>">
                                        <?php echo htmlspecialchars($item['name']); ?> (Stok: <?php echo $item['available_quantity']; ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div>
                            <label class="form-label">Jumlah *</label>
                            <input type="number" name="quantity" id="quantityInput" min="1" value="1" required class="form-input">
                        </div>
                        
                        <div>
                            <label class="form-label">Tanggal Mulai *</label>
                            <input type="date" name="borrow_start_date" id="startDate" required class="form-input" min="<?php echo date('Y-m-d'); ?>">
                        </div>
                        
                        <div>
                            <label class="form-label">Tanggal Selesai *</label>
                            <input type="date" name="borrow_end_date" id="endDate" required class="form-input" min="<?php echo date('Y-m-d'); ?>">
                        </div>
                        
                        <div>
                            <label class="form-label">Tujuan Peminjaman</label>
                            <textarea name="purpose" rows="3" class="form-input" placeholder="Jelaskan tujuan peminjaman barang..."></textarea>
                        </div>
                    </div>
                    
                    <div class="flex justify-end space-x-3 mt-6">
                        <button type="button" onclick="closeBorrowModal()" class="btn btn-outline">
                            Batal
                        </button>
                        <button type="submit" class="btn btn-primary">
                            Ajukan
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        // Modal functions
        const borrowModal = document.getElementById('borrowModal');
        const borrowForm = document.getElementById('borrowForm');
        
        document.getElementById('borrowItemBtn').addEventListener('click', () => {
            borrowModal.classList.remove('hidden');
        });
        
        function closeBorrowModal() {
            borrowModal.classList.add('hidden');
            borrowForm.reset();
        }
        
        function updateMaxQuantity() {
            const itemSelect = document.getElementById('itemSelect');
            const quantityInput = document.getElementById('quantityInput');
            const selectedOption = itemSelect.options[itemSelect.selectedIndex];
            const maxQuantity = selectedOption.getAttribute('data-quantity');
            
            if (maxQuantity) {
                quantityInput.max = maxQuantity;
                if (parseInt(quantityInput.value) > parseInt(maxQuantity)) {
                    quantityInput.value = maxQuantity;
                }
            }
        }
        
        // Set minimum end date when start date changes
        document.getElementById('startDate').addEventListener('change', function() {
            document.getElementById('endDate').min = this.value;
        });
        
        function returnItem(id) {
            if (confirm('Apakah Anda yakin ingin mengembalikan barang ini?')) {
                // Implement return functionality
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="action" value="return_item">
                    <input type="hidden" name="borrow_request_id" value="${id}">
                    <input type="hidden" name="csrf_token" value="${document.querySelector('input[name="csrf_token"]').value}">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }
        
        function cancelRequest(id) {
            if (confirm('Apakah Anda yakin ingin membatalkan permintaan ini?')) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="action" value="cancel_request">
                    <input type="hidden" name="borrow_request_id" value="${id}">
                    <input type="hidden" name="csrf_token" value="${document.querySelector('input[name="csrf_token"]').value}">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }
        
        // Close modal when clicking outside
        borrowModal.addEventListener('click', (e) => {
            if (e.target === borrowModal) {
                closeBorrowModal();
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
