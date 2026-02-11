<?php
require_once 'config/config.php';

// Check authentication
requireAuth();

// Get current user
$user = getCurrentUser();

// Get recent items
try {
    $conn = getDBConnection();
    $stmt = $conn->prepare("SELECT i.*, c.name as category_name FROM items i LEFT JOIN categories c ON i.category_id = c.id WHERE i.is_active = TRUE ORDER BY i.created_at DESC LIMIT 6");
    $stmt->execute();
    $recentItems = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch(PDOException $e) {
    $recentItems = [];
}

// Get statistics based on role
$stats = [];
try {
    if ($user['role'] === 'admin') {
        $stmt = $conn->prepare("SELECT 
            (SELECT COUNT(*) FROM items WHERE is_active = TRUE) as total_items,
            (SELECT COUNT(*) FROM users WHERE is_active = TRUE) as total_users,
            (SELECT COUNT(*) FROM borrow_requests WHERE status = 'pending') as pending_requests,
            (SELECT COUNT(*) FROM borrow_requests WHERE status = 'approved') as active_borrows");
        $stmt->execute();
        $stats = $stmt->fetch(PDO::FETCH_ASSOC);
    } elseif ($user['role'] === 'petugas') {
        $stmt = $conn->prepare("SELECT 
            (SELECT COUNT(*) FROM borrow_requests WHERE status = 'pending') as pending_requests,
            (SELECT COUNT(*) FROM borrow_requests WHERE status = 'approved') as active_borrows,
            (SELECT COUNT(*) FROM borrow_requests WHERE status = 'overdue') as overdue_borrows");
        $stmt->execute();
        $stats = $stmt->fetch(PDO::FETCH_ASSOC);
    } else {
        // Peminjam
        $stmt = $conn->prepare("SELECT 
            (SELECT COUNT(*) FROM borrow_requests WHERE user_id = :user_id AND status = 'pending') as pending_requests,
            (SELECT COUNT(*) FROM borrow_requests WHERE user_id = :user_id AND status = 'approved') as active_borrows,
            (SELECT COUNT(*) FROM borrow_requests WHERE user_id = :user_id AND status = 'returned') as completed_borrows");
        $stmt->bindParam(':user_id', $user['id']);
        $stmt->execute();
        $stats = $stmt->fetch(PDO::FETCH_ASSOC);
    }
} catch(PDOException $e) {
    $stats = [];
}

// Get unread notifications count
$unreadCount = getUnreadNotificationsCount($user['id']);
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - <?php echo APP_NAME; ?></title>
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

    <div class="flex h-screen pt-16">
        <!-- Main Content -->
        <main class="main-content flex-1 overflow-y-auto">
            <div class="py-6">
                <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                    <!-- Welcome Message -->
                    <div class="mb-8">
                        <h2 class="text-2xl font-bold text-gray-100">
                            Selamat datang, <?php echo htmlspecialchars($user['full_name']); ?>!
                        </h2>
                        <p class="mt-1 text-gray-400">
                            <?php 
                            if ($user['role'] === 'admin') {
                                echo 'Dashboard Administrator';
                            } elseif ($user['role'] === 'petugas') {
                                echo 'Dashboard Petugas';
                            } else {
                                echo 'Dashboard Peminjam';
                            }
                            ?>
                        </p>
                    </div>

                    <!-- Statistics Cards -->
                <?php if (!empty($stats)): ?>
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
                        <?php foreach ($stats as $key => $value): ?>
                            <div class="card p-6 hover:shadow-xl transition-shadow duration-300">
                                <div class="flex items-center">
                                    <div class="flex-shrink-0">
                                        <div class="w-12 h-12 bg-blue-600 rounded-lg flex items-center justify-center">
                                            <?php if ($key === 'total_items'): ?>
                                                <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"></path>
                                                </svg>
                                            <?php elseif ($key === 'total_users'): ?>
                                                <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197m13.5-9a2.5 2.5 0 11-5 0 2.5 2.5 0 015 0z"></path>
                                                </svg>
                                            <?php elseif ($key === 'pending_requests'): ?>
                                                <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                                </svg>
                                            <?php elseif ($key === 'active_borrows'): ?>
                                                <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z"></path>
                                                </svg>
                                            <?php elseif ($key === 'overdue_borrows'): ?>
                                                <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                                </svg>
                                            <?php elseif ($key === 'completed_borrows'): ?>
                                                <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                                </svg>
                                            <?php else: ?>
                                                <svg class="w-6 h-6 text-white" fill="currentColor" viewBox="0 0 20 20">
                                                    <path d="M9 2a1 1 0 000 2h2a1 1 0 100-2H9z"></path>
                                                    <path fill-rule="evenodd" d="M4 5a2 2 0 012-2 1 1 0 000 2H6a2 2 0 100 4h2a2 2 0 100-4h-.5a1 1 0 000-2H8a2 2 0 012-2h2a2 2 0 012 2v9a2 2 0 01-2 2H6a2 2 0 01-2-2V5z" clip-rule="evenodd"></path>
                                                </svg>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <div class="ml-5 w-0 flex-1">
                                        <dl>
                                            <dt class="text-sm font-medium text-gray-400 truncate uppercase tracking-wide">
                                                <?php 
                                                $labels = [
                                                    'total_items' => 'Total Barang',
                                                    'total_users' => 'Total User',
                                                    'pending_requests' => 'Permintaan Pending',
                                                    'active_borrows' => 'Peminjaman Aktif',
                                                    'overdue_borrows' => 'Peminjaman Terlambat',
                                                    'completed_borrows' => 'Peminjaman Selesai'
                                                ];
                                                echo $labels[$key] ?? ucfirst(str_replace('_', ' ', $key));
                                                ?>
                                            </dt>
                                            <dd class="text-2xl font-bold text-gray-100 mt-1">
                                                <?php echo number_format($value); ?>
                                            </dd>
                                        </dl>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                    <!-- Recent Items -->
                    <div class="card">
                        <div class="px-6 py-4 border-b border-gray-700 flex justify-between items-center">
                            <h3 class="text-lg font-medium text-gray-100">Barang Terbaru</h3>
                            <?php if ($user['role'] === 'admin'): ?>
                                <a href="manage_items.php" class="btn btn-outline text-sm">
                                    <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6"></path>
                                    </svg>
                                    Kelola Semua
                                </a>
                            <?php elseif ($user['role'] === 'peminjam'): ?>
                                <a href="my_borrows.php" class="btn btn-outline text-sm">
                                    <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6"></path>
                                    </svg>
                                    Lihat Semua
                                </a>
                            <?php endif; ?>
                        </div>
                        <div class="p-6">
                            <?php if (!empty($recentItems)): ?>
                                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                                    <?php foreach ($recentItems as $item): ?>
                                        <div class="item-card">
                                            <?php if ($item['image']): ?>
                                                <img src="uploads/items/<?php echo htmlspecialchars($item['image']); ?>" 
                                                     alt="<?php echo htmlspecialchars($item['name']); ?>"
                                                     class="w-full h-48 object-cover">
                                            <?php else: ?>
                                                <div class="w-full h-48 bg-gray-700 flex items-center justify-center">
                                                    <svg class="w-16 h-16 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                                                    </svg>
                                                </div>
                                            <?php endif; ?>
                                            <div class="item-card-content">
                                                <h4 class="text-lg font-medium text-gray-100 mb-2">
                                                    <?php echo htmlspecialchars($item['name']); ?>
                                                </h4>
                                                <p class="text-gray-400 text-sm mb-3">
                                                    <?php echo htmlspecialchars(substr($item['description'] ?? '', 0, 100)) . '...'; ?>
                                                </p>
                                                <div class="flex justify-between items-center">
                                                    <span class="badge badge-info">
                                                        <?php echo htmlspecialchars($item['category_name'] ?? 'Uncategorized'); ?>
                                                    </span>
                                                    <span class="text-sm text-gray-400">
                                                        Stok: <?php echo $item['available_quantity']; ?>
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <p class="text-gray-400 text-center py-8">Belum ada barang yang tersedia.</p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <!-- Flash Messages -->
    <?php 
    $flashTypes = ['success', 'error', 'warning', 'info'];
    foreach ($flashTypes as $type):
        $message = getFlashMessage($type);
        if ($message):
    ?>
        <div class="fixed top-4 right-4 z-50 notification notification-<?php echo $type; ?> animate-slide-up max-w-sm">
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php 
        endif;
    endforeach;
    ?>

    <script>
        // Mobile menu toggle
        const mobileMenuBtn = document.getElementById('mobileMenuBtn');
        const sidebar = document.getElementById('sidebar');
        
        mobileMenuBtn?.addEventListener('click', () => {
            sidebar.classList.toggle('open');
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
