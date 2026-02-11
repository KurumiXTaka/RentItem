<?php
// This file should be included in pages that need the header
$user = getCurrentUser();
$unreadCount = getUnreadNotificationsCount($user['id']);
?>

<!-- Header -->
<header id="mainHeader" class="bg-gray-800 shadow-sm border-b border-gray-700 fixed top-0 left-0 right-0 z-40 header-visible">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex justify-between items-center h-16">
            <div class="flex items-center">
                <button id="mobileMenuBtn" class="lg:hidden p-2 rounded-md text-gray-400 hover:text-gray-100 hover:bg-gray-700">
                    <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                    </svg>
                </button>
                <h1 class="ml-4 lg:ml-0 text-xl font-semibold text-gray-100">
                    <?php echo APP_NAME; ?>
                </h1>
            </div>
            
            <div class="flex items-center space-x-4">
                <!-- Notifications -->
                <div class="relative">
                    <button id="notificationBtn" class="p-2 rounded-full text-gray-400 hover:text-gray-100 hover:bg-gray-700 relative">
                        <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"></path>
                        </svg>
                        <?php if ($unreadCount > 0): ?>
                            <span class="absolute top-0 right-0 block h-2 w-2 rounded-full bg-red-500"></span>
                        <?php endif; ?>
                    </button>
                </div>
                
                <!-- User Menu -->
                <div class="relative">
                    <button id="userMenuBtn" class="flex items-center space-x-3 text-sm rounded-full focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-offset-gray-800 focus:ring-blue-500">
                        <div class="h-8 w-8 rounded-full bg-blue-600 flex items-center justify-center">
                            <span class="text-white font-medium">
                                <?php echo strtoupper(substr($user['full_name'], 0, 1)); ?>
                            </span>
                        </div>
                        <span class="hidden md:block text-gray-300"><?php echo htmlspecialchars($user['full_name']); ?></span>
                        <svg class="h-5 w-5 text-gray-400" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd"></path>
                        </svg>
                    </button>
                </div>
            </div>
        </div>
    </div>
</header>

<script>
// Header scroll behavior
let lastScrollTop = 0;
let scrollTimer = null;
const header = document.getElementById('mainHeader');

window.addEventListener('scroll', function() {
    const scrollTop = window.pageYOffset || document.documentElement.scrollTop;
    
    // Clear existing timer
    if (scrollTimer) {
        clearTimeout(scrollTimer);
    }
    
    // Hide header when scrolling down
    if (scrollTop > lastScrollTop && scrollTop > 100) {
        header.classList.remove('header-visible');
        header.classList.add('header-hidden');
    } else {
        // Show header when scrolling up or at top
        header.classList.remove('header-hidden');
        header.classList.add('header-visible');
    }
    
    lastScrollTop = scrollTop;
    
    // Set timer to show header after scrolling stops
    scrollTimer = setTimeout(function() {
        if (scrollTop <= 100) {
            header.classList.remove('header-hidden');
            header.classList.add('header-visible');
        }
    }, 150);
});

// Hide header when clicking navigation links (except dashboard)
document.addEventListener('DOMContentLoaded', function() {
    const navLinks = document.querySelectorAll('.nav-link');
    
    navLinks.forEach(link => {
        link.addEventListener('click', function(e) {
            const href = this.getAttribute('href');
            
            // Hide header if not dashboard
            if (href && href !== 'dashboard.php' && !href.includes('dashboard')) {
                header.classList.remove('header-visible');
                header.classList.add('header-hidden');
                
                // Show header after a delay to allow page transition
                setTimeout(() => {
                    header.classList.remove('header-hidden');
                    header.classList.add('header-visible');
                }, 1000);
            } else {
                // Always show header for dashboard
                header.classList.remove('header-hidden');
                header.classList.add('header-visible');
            }
        });
    });
});
</script>
