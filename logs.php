<?php
require_once 'config/config.php';

// Check authentication and role
requireAuth();
requireRole('admin');

$user = getCurrentUser();

// Get activity logs with pagination
try {
    $conn = getDBConnection();
    
    $page = intval($_GET['page'] ?? 1);
    $search = clean($_GET['search'] ?? '');
    $action = clean($_GET['action'] ?? '');
    $dateFrom = $_GET['date_from'] ?? '';
    $dateTo = $_GET['date_to'] ?? '';
    
    $whereClause = "WHERE 1=1";
    $params = [];
    
    if (!empty($search)) {
        $whereClause .= " AND (al.action LIKE :search OR al.description LIKE :search OR u.full_name LIKE :search)";
        $params[':search'] = '%' . $search . '%';
    }
    
    if (!empty($action)) {
        $whereClause .= " AND al.action = :action";
        $params[':action'] = $action;
    }
    
    if (!empty($dateFrom)) {
        $whereClause .= " AND DATE(al.created_at) >= :date_from";
        $params[':date_from'] = $dateFrom;
    }
    
    if (!empty($dateTo)) {
        $whereClause .= " AND DATE(al.created_at) <= :date_to";
        $params[':date_to'] = $dateTo;
    }
    
    // Count total logs
    $countSql = "SELECT COUNT(*) as total FROM activity_logs al LEFT JOIN users u ON al.user_id = u.id $whereClause";
    $stmt = $conn->prepare($countSql);
    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value);
    }
    $stmt->execute();
    $totalLogs = $stmt->fetch(PDO::FETCH_ASSOC)['total'];
    
    $pagination = getPagination($totalLogs, 50, $page); // 50 logs per page
    
    // Get logs
    $sql = "SELECT al.*, u.full_name, u.username 
            FROM activity_logs al 
            LEFT JOIN users u ON al.user_id = u.id 
            $whereClause 
            ORDER BY al.created_at DESC 
            LIMIT :offset, :limit";
    $stmt = $conn->prepare($sql);
    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value);
    }
    $stmt->bindValue(':offset', $pagination['offset'], PDO::PARAM_INT);
    $stmt->bindValue(':limit', $pagination['items_per_page'], PDO::PARAM_INT);
    $stmt->execute();
    $logs = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get unique actions for filter
    $stmt = $conn->prepare("SELECT DISTINCT action FROM activity_logs ORDER BY action");
    $stmt->execute();
    $actions = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
} catch(PDOException $e) {
    $logs = [];
    $actions = [];
    $pagination = getPagination(0, 50, 1);
    $error = 'Error loading logs: ' . $e->getMessage();
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Log Aktivitas - <?php echo APP_NAME; ?></title>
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
                    <h2 class="text-2xl font-bold text-gray-100">Log Aktivitas</h2>
                    <p class="mt-1 text-gray-400">Riwayat semua aktivitas dalam sistem</p>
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

                <!-- Filters -->
                <div class="card p-6 mb-6">
                    <form method="GET" class="grid grid-cols-1 md:grid-cols-5 gap-4">
                        <div>
                            <label class="form-label">Cari</label>
                            <input type="text" name="search" placeholder="Action, deskripsi, atau user..." 
                                   class="form-input"
                                   value="<?php echo htmlspecialchars($search); ?>">
                        </div>
                        
                        <div>
                            <label class="form-label">Action</label>
                            <select name="action" class="form-input">
                                <option value="">Semua Action</option>
                                <?php foreach ($actions as $act): ?>
                                    <option value="<?php echo htmlspecialchars($act); ?>" <?php echo $action === $act ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $act))); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div>
                            <label class="form-label">Dari Tanggal</label>
                            <input type="date" name="date_from" 
                                   class="form-input"
                                   value="<?php echo htmlspecialchars($dateFrom); ?>">
                        </div>
                        
                        <div>
                            <label class="form-label">Sampai Tanggal</label>
                            <input type="date" name="date_to" 
                                   class="form-input"
                                   value="<?php echo htmlspecialchars($dateTo); ?>">
                        </div>
                        
                        <div class="flex items-end">
                            <button type="submit" class="btn btn-primary w-full">
                                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                                </svg>
                                Filter
                            </button>
                        </div>
                    </form>
                </div>

                <!-- Logs Table -->
                <div class="card">
                    <div class="overflow-x-auto">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Waktu</th>
                                    <th>User</th>
                                    <th>Action</th>
                                    <th>Deskripsi</th>
                                    <th>IP Address</th>
                                    <th>Table</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($logs)): ?>
                                    <?php foreach ($logs as $log): ?>
                                        <tr>
                                            <td>
                                                <div class="text-sm">
                                                    <div class="text-gray-100"><?php echo formatDate($log['created_at'], 'd M Y'); ?></div>
                                                    <div class="text-gray-400 text-xs"><?php echo date('H:i:s', strtotime($log['created_at'])); ?></div>
                                                </div>
                                            </td>
                                            <td>
                                                <?php if ($log['full_name']): ?>
                                                    <div class="text-sm">
                                                        <div class="text-gray-100"><?php echo htmlspecialchars($log['full_name']); ?></div>
                                                        <div class="text-gray-400 text-xs">@<?php echo htmlspecialchars($log['username']); ?></div>
                                                    </div>
                                                <?php else: ?>
                                                    <span class="text-gray-400 text-sm">System</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <span class="badge badge-info">
                                                    <?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $log['action']))); ?>
                                                </span>
                                            </td>
                                            <td class="text-gray-300 text-sm max-w-xs truncate">
                                                <?php echo htmlspecialchars($log['description'] ?? '-'); ?>
                                            </td>
                                            <td class="text-gray-400 text-sm">
                                                <?php echo htmlspecialchars($log['ip_address'] ?? '-'); ?>
                                            </td>
                                            <td class="text-gray-400 text-sm">
                                                <?php echo htmlspecialchars($log['table_name'] ?? '-'); ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="6" class="text-center text-gray-400 py-8">
                                            Tidak ada log aktivitas yang ditemukan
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
                                    dari <?php echo $pagination['total_items']; ?> log
                                </div>
                                <div class="flex space-x-2">
                                    <?php if ($pagination['has_prev']): ?>
                                        <a href="?page=<?php echo $pagination['prev_page']; ?>&search=<?php echo urlencode($search); ?>&action=<?php echo urlencode($action); ?>&date_from=<?php echo urlencode($dateFrom); ?>&date_to=<?php echo urlencode($dateTo); ?>" 
                                           class="btn btn-outline">Previous</a>
                                    <?php endif; ?>
                                    
                                    <span class="px-3 py-2 text-gray-300">
                                        Halaman <?php echo $pagination['current_page']; ?> dari <?php echo $pagination['total_pages']; ?>
                                    </span>
                                    
                                    <?php if ($pagination['has_next']): ?>
                                        <a href="?page=<?php echo $pagination['next_page']; ?>&search=<?php echo urlencode($search); ?>&action=<?php echo urlencode($action); ?>&date_from=<?php echo urlencode($dateFrom); ?>&date_to=<?php echo urlencode($dateTo); ?>" 
                                           class="btn btn-outline">Next</a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Export Button -->
                <div class="mt-6 text-center">
                    <button onclick="exportLogs()" class="btn btn-secondary">
                        <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                        </svg>
                        Export Logs
                    </button>
                </div>
            </div>
        </div>
    </main>

    <script>
        // Export logs function
        function exportLogs() {
            const params = new URLSearchParams(window.location.search);
            params.set('export', 'csv');
            window.open(window.location.pathname + '?' + params.toString(), '_blank');
        }

        // Auto-refresh logs every 30 seconds
        setInterval(() => {
            // Only refresh if not on filter form
            if (!document.activeElement || document.activeElement.tagName !== 'INPUT') {
                location.reload();
            }
        }, 30000);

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
