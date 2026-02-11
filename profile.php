<?php
require_once 'config/config.php';

// Check authentication
requireAuth();

$user = getCurrentUser();
$error = '';
$success = '';

// Handle profile update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'update_profile') {
        $fullName = clean($_POST['full_name'] ?? '');
        $email = clean($_POST['email'] ?? '');
        $phone = clean($_POST['phone'] ?? '');
        $address = clean($_POST['address'] ?? '');
        
        if (empty($fullName) || empty($email)) {
            $error = 'Nama lengkap dan email harus diisi';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Format email tidak valid';
        } else {
            $result = updateProfile($user['id'], $fullName, $email, $phone, $address);
            
            if ($result['success']) {
                setFlashMessage('success', $result['message']);
                redirect('profile.php');
            } else {
                $error = $result['message'];
            }
        }
    } elseif ($action === 'change_password') {
        $currentPassword = $_POST['current_password'] ?? '';
        $newPassword = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';
        
        if (empty($currentPassword) || empty($newPassword) || empty($confirmPassword)) {
            $error = 'Semua field password harus diisi';
        } elseif ($newPassword !== $confirmPassword) {
            $error = 'Password baru dan konfirmasi tidak cocok';
        } elseif (strlen($newPassword) < 6) {
            $error = 'Password baru minimal 6 karakter';
        } else {
            $result = changePassword($user['id'], $currentPassword, $newPassword);
            
            if ($result['success']) {
                setFlashMessage('success', $result['message']);
                redirect('profile.php');
            } else {
                $error = $result['message'];
            }
        }
    }
    
    // Refresh user data
    $user = getCurrentUser();
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profil - <?php echo APP_NAME; ?></title>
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
                    <h2 class="text-2xl font-bold text-gray-100">Profil Saya</h2>
                    <p class="mt-1 text-gray-400">Kelola informasi akun dan password Anda</p>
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

                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    <!-- Profile Information -->
                    <div class="card">
                        <div class="px-6 py-4 border-b border-gray-700">
                            <h3 class="text-lg font-medium text-gray-100">Informasi Profil</h3>
                        </div>
                        <div class="p-6">
                            <form method="POST">
                                <input type="hidden" name="action" value="update_profile">
                                <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                                
                                <div class="space-y-4">
                                    <div>
                                        <label class="form-label">Username</label>
                                        <input type="text" value="<?php echo htmlspecialchars($user['username']); ?>" 
                                               class="form-input bg-gray-700" disabled>
                                        <p class="text-xs text-gray-400 mt-1">Username tidak dapat diubah</p>
                                    </div>
                                    
                                    <div>
                                        <label class="form-label">Nama Lengkap *</label>
                                        <input type="text" name="full_name" required
                                               class="form-input"
                                               value="<?php echo htmlspecialchars($user['full_name']); ?>">
                                    </div>
                                    
                                    <div>
                                        <label class="form-label">Email *</label>
                                        <input type="email" name="email" required
                                               class="form-input"
                                               value="<?php echo htmlspecialchars($user['email']); ?>">
                                    </div>
                                    
                                    <div>
                                        <label class="form-label">Nomor Telepon</label>
                                        <input type="tel" name="phone"
                                               class="form-input"
                                               value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>">
                                    </div>
                                    
                                    <div>
                                        <label class="form-label">Alamat</label>
                                        <textarea name="address" rows="3"
                                                  class="form-input"><?php echo htmlspecialchars($user['address'] ?? ''); ?></textarea>
                                    </div>
                                    
                                    <div>
                                        <label class="form-label">Role</label>
                                        <input type="text" value="<?php echo ucfirst($user['role']); ?>" 
                                               class="form-input bg-gray-700" disabled>
                                        <p class="text-xs text-gray-400 mt-1">Role ditentukan oleh administrator</p>
                                    </div>
                                    
                                    <div>
                                        <label class="form-label">Tanggal Bergabung</label>
                                        <input type="text" value="<?php echo formatDate($user['created_at'], 'd M Y H:i'); ?>" 
                                               class="form-input bg-gray-700" disabled>
                                    </div>
                                </div>
                                
                                <div class="mt-6">
                                    <button type="submit" class="btn btn-primary">
                                        <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                                        </svg>
                                        Simpan Profil
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- Change Password -->
                    <div class="card">
                        <div class="px-6 py-4 border-b border-gray-700">
                            <h3 class="text-lg font-medium text-gray-100">Ubah Password</h3>
                        </div>
                        <div class="p-6">
                            <form method="POST">
                                <input type="hidden" name="action" value="change_password">
                                <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                                
                                <div class="space-y-4">
                                    <div>
                                        <label class="form-label">Password Saat Ini *</label>
                                        <input type="password" name="current_password" required
                                               class="form-input">
                                    </div>
                                    
                                    <div>
                                        <label class="form-label">Password Baru *</label>
                                        <input type="password" name="new_password" required
                                               class="form-input" minlength="6">
                                        <p class="text-xs text-gray-400 mt-1">Minimal 6 karakter</p>
                                    </div>
                                    
                                    <div>
                                        <label class="form-label">Konfirmasi Password Baru *</label>
                                        <input type="password" name="confirm_password" required
                                               class="form-input" minlength="6">
                                    </div>
                                </div>
                                
                                <div class="mt-6">
                                    <button type="submit" class="btn btn-warning">
                                        <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z"></path>
                                        </svg>
                                        Ubah Password
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- Activity Summary -->
                <div class="card mt-6">
                    <div class="px-6 py-4 border-b border-gray-700">
                        <h3 class="text-lg font-medium text-gray-100">Ringkasan Aktivitas</h3>
                    </div>
                    <div class="p-6">
                        <?php
                        try {
                            $conn = getDBConnection();
                            
                            if ($user['role'] === 'peminjam') {
                                $stmt = $conn->prepare("SELECT 
                                    COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending_count,
                                    COUNT(CASE WHEN status = 'approved' THEN 1 END) as approved_count,
                                    COUNT(CASE WHEN status = 'returned' THEN 1 END) as returned_count,
                                    COUNT(CASE WHEN status = 'rejected' THEN 1 END) as rejected_count
                                    FROM borrow_requests WHERE user_id = :user_id");
                                $stmt->bindParam(':user_id', $user['id']);
                                $stmt->execute();
                                $activityStats = $stmt->fetch(PDO::FETCH_ASSOC);
                                ?>
                                <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                                    <div class="text-center">
                                        <div class="text-2xl font-bold text-yellow-400"><?php echo $activityStats['pending_count']; ?></div>
                                        <div class="text-sm text-gray-400">Pending</div>
                                    </div>
                                    <div class="text-center">
                                        <div class="text-2xl font-bold text-green-400"><?php echo $activityStats['approved_count']; ?></div>
                                        <div class="text-sm text-gray-400">Disetujui</div>
                                    </div>
                                    <div class="text-center">
                                        <div class="text-2xl font-bold text-blue-400"><?php echo $activityStats['returned_count']; ?></div>
                                        <div class="text-sm text-gray-400">Dikembalikan</div>
                                    </div>
                                    <div class="text-center">
                                        <div class="text-2xl font-bold text-red-400"><?php echo $activityStats['rejected_count']; ?></div>
                                        <div class="text-sm text-gray-400">Ditolak</div>
                                    </div>
                                </div>
                                <?php
                            } elseif ($user['role'] === 'petugas') {
                                $stmt = $conn->prepare("SELECT 
                                    COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending_count,
                                    COUNT(CASE WHEN status = 'approved' THEN 1 END) as approved_count,
                                    COUNT(CASE WHEN status = 'rejected' THEN 1 END) as rejected_count
                                    FROM borrow_requests WHERE approved_by = :user_id");
                                $stmt->bindParam(':user_id', $user['id']);
                                $stmt->execute();
                                $activityStats = $stmt->fetch(PDO::FETCH_ASSOC);
                                ?>
                                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                                    <div class="text-center">
                                        <div class="text-2xl font-bold text-green-400"><?php echo $activityStats['approved_count']; ?></div>
                                        <div class="text-sm text-gray-400">Disetujui</div>
                                    </div>
                                    <div class="text-center">
                                        <div class="text-2xl font-bold text-red-400"><?php echo $activityStats['rejected_count']; ?></div>
                                        <div class="text-sm text-gray-400">Ditolak</div>
                                    </div>
                                    <div class="text-center">
                                        <div class="text-2xl font-bold text-yellow-400"><?php echo $activityStats['pending_count']; ?></div>
                                        <div class="text-sm text-gray-400">Pending</div>
                                    </div>
                                </div>
                                <?php
                            } else {
                                // Admin
                                $stmt = $conn->prepare("SELECT 
                                    COUNT(*) as total_items,
                                    COUNT(CASE WHEN created_by = :user_id THEN 1 END) as items_added
                                    FROM items WHERE is_active = TRUE");
                                $stmt->bindParam(':user_id', $user['id']);
                                $stmt->execute();
                                $activityStats = $stmt->fetch(PDO::FETCH_ASSOC);
                                ?>
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                    <div class="text-center">
                                        <div class="text-2xl font-bold text-blue-400"><?php echo $activityStats['total_items']; ?></div>
                                        <div class="text-sm text-gray-400">Total Barang</div>
                                    </div>
                                    <div class="text-center">
                                        <div class="text-2xl font-bold text-green-400"><?php echo $activityStats['items_added']; ?></div>
                                        <div class="text-sm text-gray-400">Barang Ditambahkan</div>
                                    </div>
                                </div>
                                <?php
                            }
                        } catch(PDOException $e) {
                            echo '<p class="text-gray-400">Gagal memuat statistik aktivitas</p>';
                        }
                        ?>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <script>
        // Auto-hide flash messages
        setTimeout(() => {
            const notifications = document.querySelectorAll('.notification');
            notifications.forEach(notification => {
                notification.style.transition = 'opacity 0.5s';
                notification.style.opacity = '0';
                setTimeout(() => notification.remove(), 500);
            });
        }, 5000);

        // Password confirmation validation
        document.querySelector('input[name="confirm_password"]')?.addEventListener('input', function() {
            const newPassword = document.querySelector('input[name="new_password"]').value;
            const confirmPassword = this.value;
            
            if (confirmPassword && newPassword !== confirmPassword) {
                this.setCustomValidity('Password tidak cocok');
            } else {
                this.setCustomValidity('');
            }
        });
    </script>
</body>
</html>
