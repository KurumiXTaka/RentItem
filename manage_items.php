<?php
require_once 'config/config.php';

// Check authentication and role
requireAuth();
requireRole('admin');

$user = getCurrentUser();
$error = '';
$success = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'add_item') {
        $name = clean($_POST['name'] ?? '');
        $description = clean($_POST['description'] ?? '');
        $categoryId = intval($_POST['category_id'] ?? 0);
        $stockQuantity = intval($_POST['stock_quantity'] ?? 1);
        $location = clean($_POST['location'] ?? '');
        $conditionStatus = $_POST['condition_status'] ?? 'baik';
        
        if (empty($name) || $categoryId === 0) {
            $error = 'Nama barang dan kategori harus diisi';
        } else {
            try {
                $conn = getDBConnection();
                
                // Handle image upload
                $image = '';
                if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
                    $uploadResult = uploadImage($_FILES['image'], UPLOAD_PATH);
                    if ($uploadResult['success']) {
                        $image = $uploadResult['filename'];
                    } else {
                        $error = $uploadResult['message'];
                    }
                }
                
                if (empty($error)) {
                    $stmt = $conn->prepare("INSERT INTO items (name, description, category_id, image, stock_quantity, available_quantity, location, condition_status, created_by) VALUES (:name, :description, :category_id, :image, :stock_quantity, :available_quantity, :location, :condition_status, :created_by)");
                    
                    $stmt->bindParam(':name', $name);
                    $stmt->bindParam(':description', $description);
                    $stmt->bindParam(':category_id', $categoryId);
                    $stmt->bindParam(':image', $image);
                    $stmt->bindParam(':stock_quantity', $stockQuantity);
                    $stmt->bindParam(':available_quantity', $stockQuantity);
                    $stmt->bindParam(':location', $location);
                    $stmt->bindParam(':condition_status', $conditionStatus);
                    $stmt->bindParam(':created_by', $user['id']);
                    
                    if ($stmt->execute()) {
                        $itemId = $conn->lastInsertId();
                        logActivity($user['id'], 'add_item', 'Added item: ' . $name, 'items', $itemId);
                        setFlashMessage('success', 'Barang berhasil ditambahkan');
                        redirect('manage_items.php');
                    } else {
                        $error = 'Gagal menambahkan barang';
                    }
                }
            } catch(PDOException $e) {
                $error = 'Error: ' . $e->getMessage();
            }
        }
    } elseif ($action === 'edit_item') {
        $itemId = intval($_POST['item_id'] ?? 0);
        $name = clean($_POST['name'] ?? '');
        $description = clean($_POST['description'] ?? '');
        $categoryId = intval($_POST['category_id'] ?? 0);
        $stockQuantity = intval($_POST['stock_quantity'] ?? 1);
        $location = clean($_POST['location'] ?? '');
        $conditionStatus = $_POST['condition_status'] ?? 'baik';
        
        if (empty($name) || $categoryId === 0 || $itemId === 0) {
            $error = 'Data tidak lengkap';
        } else {
            try {
                $conn = getDBConnection();
                
                // Get current item data
                $stmt = $conn->prepare("SELECT * FROM items WHERE id = :id");
                $stmt->bindParam(':id', $itemId);
                $stmt->execute();
                $currentItem = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if (!$currentItem) {
                    $error = 'Barang tidak ditemukan';
                } else {
                    // Handle image upload
                    $image = $currentItem['image'];
                    if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
                        $uploadResult = uploadImage($_FILES['image'], UPLOAD_PATH);
                        if ($uploadResult['success']) {
                            // Delete old image
                            if ($currentItem['image'] && file_exists(UPLOAD_PATH . $currentItem['image'])) {
                                unlink(UPLOAD_PATH . $currentItem['image']);
                            }
                            $image = $uploadResult['filename'];
                        } else {
                            $error = $uploadResult['message'];
                        }
                    }
                    
                    if (empty($error)) {
                        // Calculate available quantity
                        $borrowedQuantity = $currentItem['stock_quantity'] - $currentItem['available_quantity'];
                        $newAvailableQuantity = max(0, $stockQuantity - $borrowedQuantity);
                        
                        $stmt = $conn->prepare("UPDATE items SET name = :name, description = :description, category_id = :category_id, image = :image, stock_quantity = :stock_quantity, available_quantity = :available_quantity, location = :location, condition_status = :condition_status WHERE id = :id");
                        
                        $stmt->bindParam(':name', $name);
                        $stmt->bindParam(':description', $description);
                        $stmt->bindParam(':category_id', $categoryId);
                        $stmt->bindParam(':image', $image);
                        $stmt->bindParam(':stock_quantity', $stockQuantity);
                        $stmt->bindParam(':available_quantity', $newAvailableQuantity);
                        $stmt->bindParam(':location', $location);
                        $stmt->bindParam(':condition_status', $conditionStatus);
                        $stmt->bindParam(':id', $itemId);
                        
                        if ($stmt->execute()) {
                            logActivity($user['id'], 'edit_item', 'Updated item: ' . $name, 'items', $itemId);
                            setFlashMessage('success', 'Barang berhasil diperbarui');
                            redirect('manage_items.php');
                        } else {
                            $error = 'Gagal memperbarui barang';
                        }
                    }
                }
            } catch(PDOException $e) {
                $error = 'Error: ' . $e->getMessage();
            }
        }
    } elseif ($action === 'delete_item') {
        $itemId = intval($_POST['item_id'] ?? 0);
        
        if ($itemId === 0) {
            $error = 'ID barang tidak valid';
        } else {
            try {
                $conn = getDBConnection();
                
                // Check if item has active borrows
                $stmt = $conn->prepare("SELECT COUNT(*) as count FROM borrow_requests WHERE item_id = :item_id AND status IN ('approved', 'overdue')");
                $stmt->bindParam(':item_id', $itemId);
                $stmt->execute();
                $result = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($result['count'] > 0) {
                    $error = 'Tidak dapat menghapus barang yang sedang dipinjam';
                } else {
                    // Get item info for logging
                    $stmt = $conn->prepare("SELECT name, image FROM items WHERE id = :id");
                    $stmt->bindParam(':id', $itemId);
                    $stmt->execute();
                    $item = $stmt->fetch(PDO::FETCH_ASSOC);
                    
                    // Delete item
                    $stmt = $conn->prepare("UPDATE items SET is_active = FALSE WHERE id = :id");
                    $stmt->bindParam(':id', $itemId);
                    
                    if ($stmt->execute()) {
                        logActivity($user['id'], 'delete_item', 'Deleted item: ' . $item['name'], 'items', $itemId);
                        setFlashMessage('success', 'Barang berhasil dihapus');
                        redirect('manage_items.php');
                    } else {
                        $error = 'Gagal menghapus barang';
                    }
                }
            } catch(PDOException $e) {
                $error = 'Error: ' . $e->getMessage();
            }
        }
    }
}

// Get items and categories
try {
    $conn = getDBConnection();
    
    // Get categories
    $stmt = $conn->prepare("SELECT * FROM categories ORDER BY name");
    $stmt->execute();
    $categories = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get items with pagination
    $page = intval($_GET['page'] ?? 1);
    $search = clean($_GET['search'] ?? '');
    $categoryId = intval($_GET['category_id'] ?? 0);
    
    $whereClause = "WHERE i.is_active = TRUE";
    $params = [];
    
    if (!empty($search)) {
        $whereClause .= " AND (i.name LIKE :search OR i.description LIKE :search)";
        $params[':search'] = '%' . $search . '%';
    }
    
    if ($categoryId > 0) {
        $whereClause .= " AND i.category_id = :category_id";
        $params[':category_id'] = $categoryId;
    }
    
    // Count total items
    $countSql = "SELECT COUNT(*) as total FROM items i $whereClause";
    $stmt = $conn->prepare($countSql);
    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value);
    }
    $stmt->execute();
    $totalItems = $stmt->fetch(PDO::FETCH_ASSOC)['total'];
    
    $pagination = getPagination($totalItems, ITEMS_PER_PAGE, $page);
    
    // Get items
    $sql = "SELECT i.*, c.name as category_name FROM items i LEFT JOIN categories c ON i.category_id = c.id $whereClause ORDER BY i.created_at DESC LIMIT :offset, :limit";
    $stmt = $conn->prepare($sql);
    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value);
    }
    $stmt->bindValue(':offset', $pagination['offset'], PDO::PARAM_INT);
    $stmt->bindValue(':limit', $pagination['items_per_page'], PDO::PARAM_INT);
    $stmt->execute();
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
} catch(PDOException $e) {
    $items = [];
    $categories = [];
    $pagination = getPagination(0, ITEMS_PER_PAGE, 1);
    $error = 'Error loading data: ' . $e->getMessage();
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Barang - <?php echo APP_NAME; ?></title>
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
    <!-- Include header and sidebar from dashboard -->
    <?php include 'includes/header.php'; ?>
    <?php include 'includes/sidebar.php'; ?>

    <!-- Main Content -->
    <main class="main-content flex-1 overflow-y-auto">
        <div class="py-6">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="flex justify-between items-center mb-6">
                    <h2 class="text-2xl font-bold text-gray-100">Kelola Barang</h2>
                    <button id="addItemBtn" class="btn btn-primary">
                        <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
                        </svg>
                        Tambah Barang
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

                <!-- Search and Filter -->
                <div class="card p-6 mb-6">
                    <form method="GET" class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div>
                            <input type="text" name="search" placeholder="Cari barang..." 
                                   class="form-input"
                                   value="<?php echo htmlspecialchars($search); ?>">
                        </div>
                        <div>
                            <select name="category_id" class="form-input">
                                <option value="">Semua Kategori</option>
                                <?php foreach ($categories as $category): ?>
                                    <option value="<?php echo $category['id']; ?>" <?php echo $categoryId == $category['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($category['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <button type="submit" class="btn btn-secondary w-full">
                                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                                </svg>
                                Cari
                            </button>
                        </div>
                    </form>
                </div>

                <!-- Items Table -->
                <div class="card">
                    <div class="overflow-x-auto">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Gambar</th>
                                    <th>Nama Barang</th>
                                    <th>Kategori</th>
                                    <th>Stok</th>
                                    <th>Tersedia</th>
                                    <th>Lokasi</th>
                                    <th>Kondisi</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($items)): ?>
                                    <?php foreach ($items as $item): ?>
                                        <tr>
                                            <td>
                                                <?php if ($item['image']): ?>
                                                    <img src="uploads/items/<?php echo htmlspecialchars($item['image']); ?>" 
                                                         alt="<?php echo htmlspecialchars($item['name']); ?>"
                                                         class="w-16 h-16 object-cover rounded">
                                                <?php else: ?>
                                                    <div class="w-16 h-16 bg-gray-700 rounded flex items-center justify-center">
                                                        <svg class="w-8 h-8 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                                                        </svg>
                                                    </div>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <div class="text-sm font-medium text-gray-100">
                                                    <?php echo htmlspecialchars($item['name']); ?>
                                                </div>
                                                <div class="text-sm text-gray-400">
                                                    <?php echo htmlspecialchars(substr($item['description'] ?? '', 0, 50)) . '...'; ?>
                                                </div>
                                            </td>
                                            <td>
                                                <span class="badge badge-info">
                                                    <?php echo htmlspecialchars($item['category_name']); ?>
                                                </span>
                                            </td>
                                            <td class="text-gray-300"><?php echo $item['stock_quantity']; ?></td>
                                            <td class="text-gray-300"><?php echo $item['available_quantity']; ?></td>
                                            <td class="text-gray-300"><?php echo htmlspecialchars($item['location'] ?? '-'); ?></td>
                                            <td>
                                                <span class="status-badge status-<?php echo $item['condition_status']; ?>">
                                                    <?php 
                                                    $conditions = [
                                                        'baik' => 'Baik',
                                                        'rusak_ringan' => 'Rusak Ringan',
                                                        'rusak_berat' => 'Rusak Berat'
                                                    ];
                                                    echo $conditions[$item['condition_status']] ?? $item['condition_status'];
                                                    ?>
                                                </span>
                                            </td>
                                            <td>
                                                <div class="flex space-x-2">
                                                    <button onclick="editItem(<?php echo $item['id']; ?>)" 
                                                            class="text-blue-400 hover:text-blue-300">
                                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
                                                        </svg>
                                                    </button>
                                                    <button onclick="deleteItem(<?php echo $item['id']; ?>, '<?php echo htmlspecialchars($item['name']); ?>')" 
                                                            class="text-red-400 hover:text-red-300">
                                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                                                        </svg>
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="8" class="text-center text-gray-400 py-8">
                                            Tidak ada barang yang ditemukan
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
                                    dari <?php echo $pagination['total_items']; ?> barang
                                </div>
                                <div class="flex space-x-2">
                                    <?php if ($pagination['has_prev']): ?>
                                        <a href="?page=<?php echo $pagination['prev_page']; ?>&search=<?php echo urlencode($search); ?>&category_id=<?php echo $categoryId; ?>" 
                                           class="btn btn-outline">Previous</a>
                                    <?php endif; ?>
                                    
                                    <?php if ($pagination['has_next']): ?>
                                        <a href="?page=<?php echo $pagination['next_page']; ?>&search=<?php echo urlencode($search); ?>&category_id=<?php echo $categoryId; ?>" 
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

    <!-- Add/Edit Item Modal -->
    <div id="itemModal" class="fixed inset-0 bg-gray-900 bg-opacity-50 hidden overflow-y-auto h-full w-full z-50">
        <div class="relative top-20 mx-auto p-5 border w-96 shadow-lg rounded-lg bg-gray-800">
            <div class="mt-3">
                <h3 id="modalTitle" class="text-lg font-medium text-gray-100 mb-4">Tambah Barang</h3>
                <form id="itemForm" method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="add_item">
                    <input type="hidden" name="item_id" id="itemId">
                    <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                    
                    <div class="space-y-4">
                        <div>
                            <label class="form-label">Nama Barang *</label>
                            <input type="text" name="name" id="itemName" required class="form-input">
                        </div>
                        
                        <div>
                            <label class="form-label">Deskripsi</label>
                            <textarea name="description" id="itemDescription" rows="3" class="form-input"></textarea>
                        </div>
                        
                        <div>
                            <label class="form-label">Kategori *</label>
                            <select name="category_id" id="itemCategory" required class="form-input">
                                <option value="">Pilih Kategori</option>
                                <?php foreach ($categories as $category): ?>
                                    <option value="<?php echo $category['id']; ?>"><?php echo htmlspecialchars($category['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div>
                            <label class="form-label">Jumlah Stok *</label>
                            <input type="number" name="stock_quantity" id="itemStock" min="1" value="1" required class="form-input">
                        </div>
                        
                        <div>
                            <label class="form-label">Lokasi</label>
                            <input type="text" name="location" id="itemLocation" class="form-input">
                        </div>
                        
                        <div>
                            <label class="form-label">Kondisi</label>
                            <select name="condition_status" id="itemCondition" class="form-input">
                                <option value="baik">Baik</option>
                                <option value="rusak_ringan">Rusak Ringan</option>
                                <option value="rusak_berat">Rusak Berat</option>
                            </select>
                        </div>
                        
                        <div>
                            <label class="form-label">Gambar</label>
                            <input type="file" name="image" id="itemImage" accept="image/*" class="form-input">
                            <p class="text-xs text-gray-400 mt-1">Maksimal 5MB. Format: JPG, PNG, GIF</p>
                        </div>
                    </div>
                    
                    <div class="flex justify-end space-x-3 mt-6">
                        <button type="button" onclick="closeModal()" class="btn btn-outline">
                            Batal
                        </button>
                        <button type="submit" class="btn btn-primary">
                            Simpan
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        // Modal functions
        const modal = document.getElementById('itemModal');
        const form = document.getElementById('itemForm');
        const modalTitle = document.getElementById('modalTitle');
        
        document.getElementById('addItemBtn').addEventListener('click', () => {
            modalTitle.textContent = 'Tambah Barang';
            form.action.value = 'add_item';
            form.reset();
            modal.classList.remove('hidden');
        });
        
        function editItem(id) {
            // Fetch item data via AJAX or use inline data
            // For simplicity, using inline data approach
            const items = <?php echo json_encode($items); ?>;
            const item = items.find(i => i.id == id);
            
            if (item) {
                modalTitle.textContent = 'Edit Barang';
                form.action.value = 'edit_item';
                document.getElementById('itemId').value = item.id;
                document.getElementById('itemName').value = item.name;
                document.getElementById('itemDescription').value = item.description || '';
                document.getElementById('itemCategory').value = item.category_id;
                document.getElementById('itemStock').value = item.stock_quantity;
                document.getElementById('itemLocation').value = item.location || '';
                document.getElementById('itemCondition').value = item.condition_status;
                modal.classList.remove('hidden');
            }
        }
        
        function deleteItem(id, name) {
            if (confirm(`Apakah Anda yakin ingin menghapus barang "${name}"?`)) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="action" value="delete_item">
                    <input type="hidden" name="item_id" value="${id}">
                    <input type="hidden" name="csrf_token" value="${document.querySelector('input[name="csrf_token"]').value}">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }
        
        function closeModal() {
            modal.classList.add('hidden');
            form.reset();
        }
        
        // Close modal when clicking outside
        modal.addEventListener('click', (e) => {
            if (e.target === modal) {
                closeModal();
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
