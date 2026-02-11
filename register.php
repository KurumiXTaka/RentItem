<?php
require_once 'config/config.php';

// Check if user is already logged in
if (isLoggedIn()) {
    redirect('dashboard.php');
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = clean($_POST['username'] ?? '');
    $email = clean($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';
    $fullName = clean($_POST['full_name'] ?? '');
    $phone = clean($_POST['phone'] ?? '');
    $address = clean($_POST['address'] ?? '');
    
    // Validation
    if (empty($username) || empty($email) || empty($password) || empty($confirmPassword) || empty($fullName)) {
        $error = 'Semua field wajib diisi kecuali phone dan address';
    } elseif ($password !== $confirmPassword) {
        $error = 'Password dan konfirmasi password tidak cocok';
    } elseif (strlen($password) < 6) {
        $error = 'Password minimal 6 karakter';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Format email tidak valid';
    } else {
        $result = registerUser($username, $email, $password, $fullName, $phone, $address);
        
        if ($result['success']) {
            setFlashMessage('success', $result['message'] . '. Silakan login.');
            redirect('login.php');
        } else {
            $error = $result['message'];
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register - <?php echo APP_NAME; ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="assets/css/auth.css">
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
<body class="bg-gray-900 flex items-center justify-center min-h-screen py-12 px-4">
    <div class="max-w-md w-full space-y-8">
        <div>
            <div class="mx-auto h-12 w-12 flex items-center justify-center rounded-full bg-blue-600">
                <svg class="h-8 w-8 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"></path>
                </svg>
            </div>
            <h2 class="mt-6 text-center text-3xl font-extrabold text-gray-100">
                Buat Akun Baru
            </h2>
            <p class="mt-2 text-center text-sm text-gray-400">
                Daftar untuk mengakses sistem peminjaman barang
            </p>
        </div>
        
        <?php if ($error): ?>
            <div class="notification notification-error">
                <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>
        
        <form class="mt-8 space-y-6" method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
            
            <div class="space-y-4">
                <div>
                    <label for="full_name" class="form-label">Nama Lengkap *</label>
                    <input id="full_name" name="full_name" type="text" required
                           class="form-input"
                           placeholder="Masukkan nama lengkap"
                           value="<?php echo htmlspecialchars($_POST['full_name'] ?? ''); ?>">
                </div>
                
                <div>
                    <label for="username" class="form-label">Username *</label>
                    <input id="username" name="username" type="text" required
                           class="form-input"
                           placeholder="Masukkan username"
                           value="<?php echo htmlspecialchars($_POST['username'] ?? ''); ?>">
                </div>
                
                <div>
                    <label for="email" class="form-label">Email *</label>
                    <input id="email" name="email" type="email" required
                           class="form-input"
                           placeholder="Masukkan email"
                           value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>">
                </div>
                
                <div>
                    <label for="password" class="form-label">Password *</label>
                    <input id="password" name="password" type="password" required
                           class="form-input"
                           placeholder="Minimal 6 karakter">
                </div>
                
                <div>
                    <label for="confirm_password" class="form-label">Konfirmasi Password *</label>
                    <input id="confirm_password" name="confirm_password" type="password" required
                           class="form-input"
                           placeholder="Ulangi password">
                </div>
                
                <div>
                    <label for="phone" class="form-label">Nomor Telepon</label>
                    <input id="phone" name="phone" type="tel"
                           class="form-input"
                           placeholder="Masukkan nomor telepon"
                           value="<?php echo htmlspecialchars($_POST['phone'] ?? ''); ?>">
                </div>
                
                <div>
                    <label for="address" class="form-label">Alamat</label>
                    <textarea id="address" name="address" rows="3"
                              class="form-input"
                              placeholder="Masukkan alamat lengkap"><?php echo htmlspecialchars($_POST['address'] ?? ''); ?></textarea>
                </div>
            </div>
            
            <div>
                <button type="submit" class="w-full btn btn-primary">
                    Daftar
                </button>
            </div>
            
            <div class="text-center">
                <p class="text-sm text-gray-400">
                    Sudah punya akun? 
                    <a href="login.php" class="font-medium text-blue-400 hover:text-blue-300">
                        Masuk sekarang
                    </a>
                </p>
            </div>
        </form>
    </div>
    
    <script>
        // Auto-hide flash messages after 5 seconds
        setTimeout(() => {
            const notifications = document.querySelectorAll('.notification');
            notifications.forEach(notification => {
                notification.style.transition = 'opacity 0.5s';
                notification.style.opacity = '0';
                setTimeout(() => notification.remove(), 500);
            });
        }, 5000);
        
        // Password confirmation validation
        document.getElementById('confirm_password').addEventListener('input', function() {
            const password = document.getElementById('password').value;
            const confirmPassword = this.value;
            
            if (confirmPassword && password !== confirmPassword) {
                this.setCustomValidity('Password tidak cocok');
            } else {
                this.setCustomValidity('');
            }
        });
    </script>
</body>
</html>
