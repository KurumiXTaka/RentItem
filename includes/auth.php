<?php
// Authentication functions

// User registration
function registerUser($username, $email, $password, $fullName, $phone = null, $address = null) {
    try {
        $conn = getDBConnection();
        
        // Check if username or email already exists
        $stmt = $conn->prepare("SELECT id FROM users WHERE username = :username OR email = :email");
        $stmt->bindParam(':username', $username);
        $stmt->bindParam(':email', $email);
        $stmt->execute();
        
        if ($stmt->rowCount() > 0) {
            return ['success' => false, 'message' => 'Username atau email sudah digunakan'];
        }
        
        // Hash password
        $hashedPassword = password_hash($password, HASH_ALGO);
        
        // Insert new user
        $stmt = $conn->prepare("INSERT INTO users (username, email, password, full_name, phone, address) VALUES (:username, :email, :password, :full_name, :phone, :address)");
        $stmt->bindParam(':username', $username);
        $stmt->bindParam(':email', $email);
        $stmt->bindParam(':password', $hashedPassword);
        $stmt->bindParam(':full_name', $fullName);
        $stmt->bindParam(':phone', $phone);
        $stmt->bindParam(':address', $address);
        
        if ($stmt->execute()) {
            $userId = $conn->lastInsertId();
            logActivity($userId, 'register', 'User registered: ' . $username);
            return ['success' => true, 'message' => 'Registrasi berhasil'];
        }
        
        return ['success' => false, 'message' => 'Registrasi gagal'];
        
    } catch(PDOException $e) {
        return ['success' => false, 'message' => 'Error: ' . $e->getMessage()];
    }
}

// User login
function loginUser($username, $password, $remember = false) {
    try {
        $conn = getDBConnection();
        
        // Get user by username or email
        $stmt = $conn->prepare("SELECT * FROM users WHERE (username = :username OR email = :username) AND is_active = TRUE");
        $stmt->bindParam(':username', $username);
        $stmt->execute();
        
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$user || !password_verify($password, $user['password'])) {
            return ['success' => false, 'message' => 'Username atau password salah'];
        }
        
        // Set session
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['role'] = $user['role'];
        $_SESSION['full_name'] = $user['full_name'];
        
        // Handle remember me
        if ($remember) {
            $token = generateToken();
            $expires = date('Y-m-d H:i:s', time() + REMEMBER_LIFETIME);
            
            // Delete old tokens
            $stmt = $conn->prepare("DELETE FROM remember_tokens WHERE user_id = :user_id");
            $stmt->bindParam(':user_id', $user['id']);
            $stmt->execute();
            
            // Insert new token
            $stmt = $conn->prepare("INSERT INTO remember_tokens (user_id, token, expires_at) VALUES (:user_id, :token, :expires_at)");
            $stmt->bindParam(':user_id', $user['id']);
            $stmt->bindParam(':token', $token);
            $stmt->bindParam(':expires_at', $expires);
            $stmt->execute();
            
            // Set cookie
            setcookie('remember_token', $token, time() + REMEMBER_LIFETIME, '/', '', false, true);
        }
        
        logActivity($user['id'], 'login', 'User logged in: ' . $user['username']);
        
        return ['success' => true, 'message' => 'Login berhasil', 'user' => $user];
        
    } catch(PDOException $e) {
        return ['success' => false, 'message' => 'Error: ' . $e->getMessage()];
    }
}

// User logout
function logoutUser() {
    $userId = $_SESSION['user_id'] ?? null;
    
    // Clear session
    $_SESSION = array();
    
    // Destroy session
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params["path"], $params["domain"],
            $params["secure"], $params["httponly"]
        );
    }
    
    session_destroy();
    
    // Clear remember token
    if (isset($_COOKIE['remember_token'])) {
        try {
            $conn = getDBConnection();
            $stmt = $conn->prepare("DELETE FROM remember_tokens WHERE token = :token");
            $stmt->bindParam(':token', $_COOKIE['remember_token']);
            $stmt->execute();
        } catch(PDOException $e) {
            error_log("Logout error: " . $e->getMessage());
        }
        
        setcookie('remember_token', '', time() - 3600, '/', '', false, true);
    }
    
    if ($userId) {
        logActivity($userId, 'logout', 'User logged out');
    }
}

// Check remember me token
function checkRememberToken() {
    if (!isLoggedIn() && isset($_COOKIE['remember_token'])) {
        try {
            $conn = getDBConnection();
            $token = $_COOKIE['remember_token'];
            
            $stmt = $conn->prepare("SELECT t.user_id, u.* FROM remember_tokens t JOIN users u ON t.user_id = u.id WHERE t.token = :token AND t.expires_at > NOW() AND u.is_active = TRUE");
            $stmt->bindParam(':token', $token);
            $stmt->execute();
            
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($result) {
                // Set session
                $_SESSION['user_id'] = $result['user_id'];
                $_SESSION['username'] = $result['username'];
                $_SESSION['role'] = $result['role'];
                $_SESSION['full_name'] = $result['full_name'];
                
                logActivity($result['user_id'], 'auto_login', 'Auto login via remember token');
                return true;
            } else {
                // Token expired or invalid, remove cookie
                setcookie('remember_token', '', time() - 3600, '/', '', false, true);
            }
        } catch(PDOException $e) {
            error_log("Remember token error: " . $e->getMessage());
        }
    }
    
    return false;
}

// Require authentication
function requireAuth() {
    if (!isLoggedIn()) {
        setFlashMessage('error', 'Silakan login terlebih dahulu');
        redirect('login.php');
    }
}

// Require specific role
function requireRole($role) {
    requireAuth();
    
    if (!hasRole($role)) {
        setFlashMessage('error', 'Anda tidak memiliki akses ke halaman ini');
        redirect('dashboard.php');
    }
}

// Change password
function changePassword($userId, $currentPassword, $newPassword) {
    try {
        $conn = getDBConnection();
        
        // Get current password
        $stmt = $conn->prepare("SELECT password FROM users WHERE id = :id");
        $stmt->bindParam(':id', $userId);
        $stmt->execute();
        
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$user || !password_verify($currentPassword, $user['password'])) {
            return ['success' => false, 'message' => 'Password saat ini salah'];
        }
        
        // Update password
        $hashedPassword = password_hash($newPassword, HASH_ALGO);
        $stmt = $conn->prepare("UPDATE users SET password = :password, updated_at = CURRENT_TIMESTAMP WHERE id = :id");
        $stmt->bindParam(':password', $hashedPassword);
        $stmt->bindParam(':id', $userId);
        
        if ($stmt->execute()) {
            logActivity($userId, 'change_password', 'Password changed');
            return ['success' => true, 'message' => 'Password berhasil diubah'];
        }
        
        return ['success' => false, 'message' => 'Gagal mengubah password'];
        
    } catch(PDOException $e) {
        return ['success' => false, 'message' => 'Error: ' . $e->getMessage()];
    }
}

// Update profile
function updateProfile($userId, $fullName, $email, $phone = null, $address = null) {
    try {
        $conn = getDBConnection();
        
        // Check if email is already used by another user
        $stmt = $conn->prepare("SELECT id FROM users WHERE email = :email AND id != :id");
        $stmt->bindParam(':email', $email);
        $stmt->bindParam(':id', $userId);
        $stmt->execute();
        
        if ($stmt->rowCount() > 0) {
            return ['success' => false, 'message' => 'Email sudah digunakan oleh user lain'];
        }
        
        // Update profile
        $stmt = $conn->prepare("UPDATE users SET full_name = :full_name, email = :email, phone = :phone, address = :address, updated_at = CURRENT_TIMESTAMP WHERE id = :id");
        $stmt->bindParam(':full_name', $fullName);
        $stmt->bindParam(':email', $email);
        $stmt->bindParam(':phone', $phone);
        $stmt->bindParam(':address', $address);
        $stmt->bindParam(':id', $userId);
        
        if ($stmt->execute()) {
            logActivity($userId, 'update_profile', 'Profile updated');
            return ['success' => true, 'message' => 'Profil berhasil diperbarui'];
        }
        
        return ['success' => false, 'message' => 'Gagal memperbarui profil'];
        
    } catch(PDOException $e) {
        return ['success' => false, 'message' => 'Error: ' . $e->getMessage()];
    }
}
?>
