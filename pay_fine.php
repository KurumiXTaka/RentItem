<?php
require_once 'config/config.php';

// Check authentication and role
requireAuth();
requireRole('peminjam');

$user = getCurrentUser();
$error = '';
$success = '';

// Handle payment processing
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'pay_fine') {
        $returnId = intval($_POST['return_id'] ?? 0);
        
        if ($returnId === 0) {
            $error = 'ID pengembalian tidak valid';
        } else {
            try {
                $conn = getDBConnection();
                
                // Get borrow request details for overdue item
                $stmt = $conn->prepare("SELECT brq.*, i.name as item_name FROM borrow_requests brq JOIN items i ON brq.item_id = i.id WHERE brq.id = :id AND brq.user_id = :user_id AND brq.status = 'approved' AND brq.borrow_end_date < CURRENT_DATE");
                $stmt->bindParam(':id', $returnId);
                $stmt->bindParam(':user_id', $user['id']);
                $stmt->execute();
                $borrowRequest = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if (!$borrowRequest) {
                    $error = 'Data denda tidak ditemukan atau sudah dibayar';
                } else {
                    // Calculate fine
                    $fineAmount = calculateFine($borrowRequest['borrow_end_date']);
                    
                    // Create return record with fine
                    $stmt = $conn->prepare("INSERT INTO borrow_returns (borrow_request_id, return_date, actual_return_date, condition_returned, fine_amount, fine_paid, processed_by) VALUES (:borrow_request_id, :return_date, :actual_return_date, 'baik', :fine_amount, TRUE, :processed_by)");
                    $stmt->bindParam(':borrow_request_id', $returnId);
                    $stmt->bindParam(':return_date', $borrowRequest['borrow_end_date']);
                    $stmt->bindParam(':actual_return_date', date('Y-m-d'));
                    $stmt->bindParam(':fine_amount', $fineAmount);
                    $stmt->bindParam(':processed_by', $user['id']);
                    
                    if ($stmt->execute()) {
                        // Update borrow request status
                        $stmt = $conn->prepare("UPDATE borrow_requests SET status = 'returned', updated_at = NOW() WHERE id = :id");
                        $stmt->bindParam(':id', $returnId);
                        $stmt->execute();
                        
                        // Update item quantity
                        $stmt = $conn->prepare("UPDATE items SET available_quantity = available_quantity + :quantity WHERE id = :id");
                        $stmt->bindParam(':quantity', $borrowRequest['quantity_requested']);
                        $stmt->bindParam(':id', $borrowRequest['item_id']);
                        $stmt->execute();
                        
                        logActivity($user['id'], 'pay_fine', 'Paid fine for item: ' . $borrowRequest['item_name'] . ' - Amount: Rp ' . number_format($fineAmount, 0, ',', '.'), 'borrow_requests', $returnId);
                        setFlashMessage('success', 'Pembayaran denda berhasil sebesar Rp ' . number_format($fineAmount, 0, ',', '.') . '. Barang telah dikembalikan secara otomatis.');
                        redirect('pay_fine.php');
                    } else {
                        $error = 'Gagal memproses pembayaran';
                    }
                }
            } catch(PDOException $e) {
                $error = 'Error: ' . $e->getMessage();
            }
        }
    }
}

// Get unpaid fines
try {
    $conn = getDBConnection();
    
    // Get overdue items that haven't been returned yet
    $stmt = $conn->prepare("SELECT brq.*, i.name as item_name, i.image as item_image, c.name as category_name,
                DATEDIFF(CURRENT_DATE, brq.borrow_end_date) as days_late
            FROM borrow_requests brq 
            JOIN items i ON brq.item_id = i.id 
            LEFT JOIN categories c ON i.category_id = c.id 
            WHERE brq.user_id = :user_id 
            AND brq.status = 'approved' 
            AND brq.borrow_end_date < CURRENT_DATE
            AND NOT EXISTS (
                SELECT 1 FROM borrow_returns br 
                WHERE br.borrow_request_id = brq.id 
                AND br.fine_paid = TRUE
            )
            ORDER BY brq.borrow_end_date DESC");
    $stmt->bindParam(':user_id', $user['id']);
    $stmt->execute();
    $overdueItems = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Process overdue items to calculate fines
    $unpaidFines = [];
    foreach ($overdueItems as $item) {
        $fineAmount = calculateFine($item['borrow_end_date']);
        if ($fineAmount > 0) {
            $unpaidFines[] = [
                'id' => $item['id'],
                'borrow_request_id' => $item['id'],
                'item_name' => $item['item_name'],
                'item_image' => $item['item_image'],
                'category_name' => $item['category_name'],
                'borrow_end_date' => $item['borrow_end_date'],
                'days_late' => $item['days_late'],
                'fine_amount' => $fineAmount
            ];
        }
    }
    
} catch(PDOException $e) {
    $unpaidFines = [];
    $error = 'Error loading data: ' . $e->getMessage();
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pembayaran Denda - <?php echo APP_NAME; ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="assets/css/components.css">
    <script src="https://cdn.jsdelivr.net/npm/qrcode-generator@1.4.4/qrcode.min.js"></script>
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
                    <h2 class="text-2xl font-bold text-gray-100">Pembayaran Denda</h2>
                    <p class="mt-1 text-gray-400">Bayar denda peminjaman terlambat menggunakan QR Code</p>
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

                <?php if (!empty($unpaidFines)): ?>
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                        <?php foreach ($unpaidFines as $fine): ?>
                            <div class="card">
                                <div class="p-6">
                                    <div class="flex items-center mb-4">
                                        <?php if ($fine['item_image']): ?>
                                            <img src="uploads/items/<?php echo htmlspecialchars($fine['item_image']); ?>" 
                                                 alt="<?php echo htmlspecialchars($fine['item_name']); ?>"
                                                 class="w-16 h-16 object-cover rounded mr-4">
                                        <?php else: ?>
                                            <div class="w-16 h-16 bg-gray-700 rounded flex items-center justify-center mr-4">
                                                <svg class="w-8 h-8 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                                                </svg>
                                            </div>
                                        <?php endif; ?>
                                        <div>
                                            <h3 class="text-lg font-medium text-gray-100"><?php echo htmlspecialchars($fine['item_name']); ?></h3>
                                            <p class="text-sm text-gray-400"><?php echo htmlspecialchars($fine['category_name'] ?? '-'); ?></p>
                                        </div>
                                    </div>
                                    
                                    <div class="space-y-2 mb-4">
                                        <div class="flex justify-between text-sm">
                                            <span class="text-gray-400">Tanggal Kembali:</span>
                                            <span class="text-gray-300"><?php echo formatDate($fine['borrow_end_date']); ?></span>
                                        </div>
                                        <div class="flex justify-between text-sm">
                                            <span class="text-gray-400">Terlambat:</span>
                                            <span class="text-red-400"><?php echo $fine['days_late']; ?> hari</span>
                                        </div>
                                        <div class="flex justify-between text-sm font-medium">
                                            <span class="text-gray-400">Total Denda:</span>
                                            <span class="text-red-400">Rp <?php echo number_format($fine['fine_amount'], 0, ',', '.'); ?></span>
                                        </div>
                                    </div>
                                    
                                    <button onclick="showQRCode(<?php echo $fine['id']; ?>, '<?php echo htmlspecialchars($fine['item_name']); ?>', <?php echo $fine['fine_amount']; ?>)" 
                                            class="w-full btn btn-primary">
                                        <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z"></path>
                                        </svg>
                                        Bayar dengan QR Code
                                    </button>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="card p-12 text-center">
                        <svg class="w-24 h-24 text-green-500 mx-auto mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                        </svg>
                        <h3 class="text-xl font-medium text-gray-100 mb-2">Tidak Ada Denda</h3>
                        <p class="text-gray-400">Anda tidak memiliki denda yang perlu dibayar saat ini.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </main>

    <!-- QR Code Modal -->
    <div id="qrModal" class="fixed inset-0 bg-gray-900 bg-opacity-50 hidden overflow-y-auto h-full w-full z-50">
        <div class="relative top-20 mx-auto p-5 border w-96 shadow-lg rounded-lg bg-gray-800">
            <div class="mt-3 text-center">
                <h3 class="text-lg font-medium text-gray-100 mb-4">Scan QR Code untuk Pembayaran</h3>
                
                <div class="mb-4">
                    <div class="bg-white p-4 rounded-lg inline-block">
                        <div id="qrcode"></div>
                    </div>
                </div>
                
                <div class="mb-4">
                    <p class="text-gray-300 mb-2">
                        <strong>Barang:</strong> <span id="modalItemName"></span>
                    </p>
                    <p class="text-gray-300 mb-2">
                        <strong>Jumlah:</strong> <span id="modalAmount" class="text-red-400 font-bold"></span>
                    </p>
                    <p class="text-sm text-gray-400">
                        Scan QR Code di atas menggunakan aplikasi pembayaran atau klik tombol "Simulasi Pembayaran" untuk testing.
                    </p>
                </div>
                
                <form id="paymentForm" method="POST">
                    <input type="hidden" name="action" value="pay_fine">
                    <input type="hidden" name="return_id" id="modalReturnId">
                    <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                    
                    <div class="flex justify-end space-x-3">
                        <button type="button" onclick="closeQRModal()" class="btn btn-outline">
                            Batal
                        </button>
                        <button type="button" onclick="simulatePayment()" class="btn btn-success">
                            <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                            </svg>
                            Simulasi Pembayaran
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        let currentReturnId = null;
        
        function showQRCode(returnId, itemName, amount) {
            currentReturnId = returnId;
            
            // Set modal data
            document.getElementById('modalReturnId').value = returnId;
            document.getElementById('modalItemName').textContent = itemName;
            document.getElementById('modalAmount').textContent = 'Rp ' + amount.toLocaleString('id-ID');
            
            // Generate QR Code
            const qr = qrcode(0, 'M');
            qr.addData(`PAY_FINE:${returnId}:${amount}:${Date.now()}`);
            qr.make();
            
            document.getElementById('qrcode').innerHTML = qr.createImgTag(5, 10);
            
            // Show modal
            document.getElementById('qrModal').classList.remove('hidden');
        }
        
        function closeQRModal() {
            document.getElementById('qrModal').classList.add('hidden');
            document.getElementById('qrcode').innerHTML = '';
        }
        
        function simulatePayment() {
            if (currentReturnId) {
                // Simulate QR code scanning
                const qrData = `PAY_FINE:${currentReturnId}:${Date.now()}`;
                console.log('QR Code scanned:', qrData);
                
                // Submit payment form
                document.getElementById('paymentForm').submit();
            }
        }
        
        // Close modal when clicking outside
        document.getElementById('qrModal').addEventListener('click', (e) => {
            if (e.target === document.getElementById('qrModal')) {
                closeQRModal();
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
