<?php
require_once 'includes/init.php';

//categories and subcategories (same as UC4)
$categories_subcategories = [
    'Web Development' => [
        'Frontend Development',
        'Backend Development',
        'Full Stack Development',
        'WordPress Development',
        'E-commerce Development',
        'Web Application Development'
    ],
    'Graphic Design' => [
        'Logo Design',
        'Brand Identity',
        'Print Design',
        'Packaging Design',
        'Illustration',
        'UI/UX Design'
    ],
    'Writing & Translation' => [
        'Content Writing',
        'Copywriting',
        'Technical Writing',
        'Translation',
        'Proofreading',
        'Creative Writing'
    ],
    'Digital Marketing' => [
        'SEO Services',
        'Social Media Marketing',
        'Email Marketing',
        'PPC Advertising',
        'Content Marketing',
        'Influencer Marketing'
    ],
    'Video & Animation' => [
        'Video Editing',
        'Animation',
        'Motion Graphics',
        'Explainer Videos',
        'Product Videos',
        '3D Animation'
    ],
    'Music & Audio' => [
        'Music Production',
        'Voice Over',
        'Audio Editing',
        'Podcast Editing',
        'Sound Design',
        'Mixing & Mastering'
    ],
    'Business Consulting' => [
        'Business Strategy',
        'Financial Consulting',
        'HR Consulting',
        'Marketing Consulting',
        'Operations Consulting',
        'Legal Consulting'
    ],
    'Tutoring & Education' => [
        'Academic Tutoring',
        'Language Teaching',
        'Test Preparation',
        'Skill Training',
        'Online Courses',
        'Career Coaching'
    ]
];

//Build flat list of all subcategories for validation
$all_subcategories = [];
foreach ($categories_subcategories as $cat => $subs) {
    foreach ($subs as $sub) {
        $all_subcategories[$sub] = $cat;
    }
}

//sort options
$sort_options = [
    'newest' => 'Newest First',
    'price_asc' => 'Price: Low to High',
    'price_desc' => 'Price: High to Low',
    'delivery_asc' => 'Fastest Delivery',
    'featured_first' => 'Featured First'
];

//pagination config
$page_size = 4;

//get and validate parameters
// q is the search query 
$q = isset($_GET['q']) ? trim($_GET['q']) : '';
$category = isset($_GET['category']) ? trim($_GET['category']) : '';
$subcat = isset($_GET['subcat']) ? trim($_GET['subcat']) : '';
$min_price = isset($_GET['min_price']) && is_numeric($_GET['min_price']) ? (float) $_GET['min_price'] : null;
$max_price = isset($_GET['max_price']) && is_numeric($_GET['max_price']) ? (float) $_GET['max_price'] : null;
$max_delivery = isset($_GET['max_delivery']) && is_numeric($_GET['max_delivery']) ? (int) $_GET['max_delivery'] : null;
$sort = isset($_GET['sort']) && array_key_exists($_GET['sort'], $sort_options) ? $_GET['sort'] : 'newest';
$page = isset($_GET['page']) && is_numeric($_GET['page']) && (int) $_GET['page'] > 0 ? (int) $_GET['page'] : 1;

// Validate category against allowlist
if ($category !== '' && !array_key_exists($category, $categories_subcategories)) {
    $category = '';
}

// Validate subcategory against allowlist
if ($subcat !== '' && !array_key_exists($subcat, $all_subcategories)) {
    $subcat = '';
}

// Validate numeric ranges
if ($min_price !== null && ($min_price < 0 || $min_price > 999999)) {
    $min_price = null;
}
if ($max_price !== null && ($max_price < 0 || $max_price > 999999)) {
    $max_price = null;
}
if ($max_delivery !== null && ($max_delivery < 1 || $max_delivery > 365)) {
    $max_delivery = null;
}

//database connection
$pdo = db_connect();
$services = [];
$total_services = 0;
$total_pages = 1;
$error = null;

// buliding the query based on what the user selected
try {
    //build dynamic where clause
    $where_conditions = ['s.status = :status'];
    $params = [':status' => 'Active'];

    // keyword search (title OR description)
    if ($q !== '') {
        $where_conditions[] = '(s.title LIKE :kw OR s.description LIKE :kw)';
        $params[':kw'] = '%' . $q . '%';
    }

    // Category filter
    if ($category !== '') {
        $where_conditions[] = 's.category = :category';
        $params[':category'] = $category;
    }

    // Subcategory filter
    if ($subcat !== '') {
        $where_conditions[] = 's.subcategory = :subcat';
        $params[':subcat'] = $subcat;
    }

    // Price range filters
    if ($min_price !== null) {
        $where_conditions[] = 's.price >= :min_price';
        $params[':min_price'] = $min_price;
    }
    if ($max_price !== null) {
        $where_conditions[] = 's.price <= :max_price';
        $params[':max_price'] = $max_price;
    }

    // Delivery time filter
    if ($max_delivery !== null) {
        $where_conditions[] = 's.delivery_time <= :max_delivery';
        $params[':max_delivery'] = $max_delivery;
    }

    // add WHERE and AND to the where clause
    $where_clause = 'WHERE ' . implode(' AND ', $where_conditions);

    // count total for pagination
    $count_sql = "SELECT COUNT(*) FROM services s $where_clause";
    $count_stmt = $pdo->prepare($count_sql);
    $count_stmt->execute($params);
    // get total services number
    $total_services = (int) $count_stmt->fetchColumn();
    // calculate total pages
    $total_pages = max(1, (int) ceil($total_services / $page_size));

    // Adjust page if out of bounds
    if ($page > $total_pages) {
        $page = $total_pages;
    }

    // build order by clause
    switch ($sort) {
        case 'price_asc':
            $order_by = 'ORDER BY s.price ASC';
            break;
        case 'price_desc':
            $order_by = 'ORDER BY s.price DESC';
            break;
        case 'delivery_asc':
            $order_by = 'ORDER BY s.delivery_time ASC';
            break;
        case 'featured_first':
            $order_by = "ORDER BY CASE WHEN s.featured_status = 'Yes' THEN 0 ELSE 1 END ASC, s.created_date DESC";
            break;
        case 'newest':
        default:
            $order_by = 'ORDER BY s.created_date DESC';
            break;
    }

    // fetch services with pagination
    $offset = ($page - 1) * $page_size;

    $sql = "SELECT s.*, u.first_name, u.last_name, u.profile_photo 
            FROM services s 
            JOIN users u ON s.freelancer_id = u.user_id 
            $where_clause 
            $order_by 
            LIMIT :limit OFFSET :offset";

    $stmt = $pdo->prepare($sql);

    // Bind all filter params
    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value);
    }

    // Bind pagination params as integers
    $stmt->bindValue(':limit', $page_size, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);

    $stmt->execute();
    $services = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // fetch featured services (for separate section, only on page 1 with no search or filters)
    $featured_services = [];
    $has_any_filters = ($q !== '' || $category !== '' || $subcat !== '' || $min_price !== null || $max_price !== null || $max_delivery !== null);
    if ($page === 1 && !$has_any_filters) {
        $featured_sql = "SELECT s.*, u.first_name, u.last_name, u.profile_photo 
                         FROM services s 
                         JOIN users u ON s.freelancer_id = u.user_id 
                         WHERE s.status = :status AND s.featured_status = :featured 
                         ORDER BY s.created_date DESC 
                         LIMIT 4";
        $featured_stmt = $pdo->prepare($featured_sql);
        $featured_stmt->execute([':status' => 'Active', ':featured' => 'Yes']);
        $featured_services = $featured_stmt->fetchAll(PDO::FETCH_ASSOC);
    }

} catch (PDOException $e) {
    $error = "Error fetching services: " . $e->getMessage();
}

// build query string for pagination
function build_query_string($params, $exclude = [])
{
    $query_params = [];
    foreach ($params as $key => $value) {
        if (!in_array($key, $exclude) && $value !== '' && $value !== null) {
            $query_params[$key] = $value;
        }
    }
    return http_build_query($query_params);
}

$filter_params = [
    'q' => $q,
    'category' => $category,
    'subcat' => $subcat,
    'min_price' => $min_price,
    'max_price' => $max_price,
    'max_delivery' => $max_delivery,
    'sort' => $sort !== 'newest' ? $sort : ''
];

$base_query = build_query_string($filter_params);
$has_filters = ($q !== '' || $category !== '' || $subcat !== '' || $min_price !== null || $max_price !== null || $max_delivery !== null);
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Browse Services - GitLancerHub</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>

<body>
    <?php include 'includes/header.php'; ?>

    <div class="page">
        <?php include 'includes/nav.php'; ?>

        <main id="main-content" class="main-content">
            <h1>Browse Services</h1>

            <!-- Filters Panel -->
            <form action="browse-services.php" method="GET" class="filters-panel">
                <div class="filters-row">
                    <!-- Search -->
                    <div class="filter-group filter-group-search">
                        <label for="filter-q">Search</label>
                        <input type="text" id="filter-q" name="q" placeholder="Search services..."
                            value="<?php echo htmlspecialchars($q); ?>">
                    </div>

                    <!-- Category -->
                    <div class="filter-group">
                        <label for="filter-category">Category</label>
                        <select id="filter-category" name="category">
                            <option value="">All Categories</option>
                            <?php foreach ($categories_subcategories as $cat_name => $subs): ?>
                                <option value="<?php echo htmlspecialchars($cat_name); ?>" <?php echo $category === $cat_name ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($cat_name); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Subcategory (with optgroups) -->
                    <div class="filter-group">
                        <label for="filter-subcat">Subcategory</label>
                        <select id="filter-subcat" name="subcat">
                            <option value="">All Subcategories</option>
                            <?php foreach ($categories_subcategories as $cat_name => $subs): ?>
                                <optgroup label="<?php echo htmlspecialchars($cat_name); ?>">
                                    <?php foreach ($subs as $sub_name): ?>
                                        <option value="<?php echo htmlspecialchars($sub_name); ?>" <?php echo $subcat === $sub_name ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($sub_name); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </optgroup>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="filters-row">
                    <!-- Price Range -->
                    <div class="filter-group filter-group-sm">
                        <label for="filter-min-price">Min Price ($)</label>
                        <input type="number" id="filter-min-price" name="min_price" min="0" step="0.01" placeholder="0"
                            value="<?php echo $min_price !== null ? htmlspecialchars($min_price) : ''; ?>">
                    </div>

                    <div class="filter-group filter-group-sm">
                        <label for="filter-max-price">Max Price ($)</label>
                        <input type="number" id="filter-max-price" name="max_price" min="0" step="0.01"
                            placeholder="Any"
                            value="<?php echo $max_price !== null ? htmlspecialchars($max_price) : ''; ?>">
                    </div>

                    <!-- Delivery Time -->
                    <div class="filter-group filter-group-sm">
                        <label for="filter-max-delivery">Max Delivery (days)</label>
                        <input type="number" id="filter-max-delivery" name="max_delivery" min="1" max="365"
                            placeholder="Any"
                            value="<?php echo $max_delivery !== null ? htmlspecialchars($max_delivery) : ''; ?>">
                    </div>

                    <!-- Sort -->
                    <div class="filter-group">
                        <label for="filter-sort">Sort By</label>
                        <select id="filter-sort" name="sort">
                            <?php foreach ($sort_options as $sort_key => $sort_label): ?>
                                <option value="<?php echo htmlspecialchars($sort_key); ?>" <?php echo $sort === $sort_key ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($sort_label); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Actions -->
                    <div class="filter-group filter-actions">
                        <label>&nbsp;</label>
                        <div class="filter-buttons">
                            <button type="submit" class="btn btn-primary btn-sm">Apply Filters</button>
                            <?php if ($has_filters): ?>
                                <a href="browse-services.php" class="btn btn-secondary btn-sm">Clear</a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </form>

            <!-- Results Summary -->
            <div class="results-summary">
                <!-- if the user types a search keyword -->
                <?php if ($q !== ''): ?>
                    <p>
                        <!-- desplay the keyword -->
                        Search results for "<strong><?php echo htmlspecialchars($q); ?></strong>"
                        — <strong><?php echo $total_services; ?></strong>
                        result<?php echo $total_services !== 1 ? 's' : ''; ?> found
                        <a href="<?php echo build_query_string($filter_params, ['q']) !== '' ? 'browse-services.php?' . build_query_string($filter_params, ['q']) : 'browse-services.php'; ?>"
                            class="clear-filter-link">Show All Services</a>
                    </p>
                <?php endif; ?>
                <!-- if the user selects a category -->
                <?php if ($category !== ''): ?>
                    <p>
                        Category: <strong><?php echo htmlspecialchars($category); ?></strong>
                        <?php if ($subcat !== ''): ?>
                            › <strong><?php echo htmlspecialchars($subcat); ?></strong>
                        <?php endif; ?>
                        <?php if ($q === ''): ?>
                            — <strong><?php echo $total_services; ?></strong>
                            result<?php echo $total_services !== 1 ? 's' : ''; ?>
                        <?php endif; ?>
                        <a href="<?php echo build_query_string($filter_params, ['category', 'subcat']) !== '' ? 'browse-services.php?' . build_query_string($filter_params, ['category', 'subcat']) : 'browse-services.php'; ?>"
                            class="clear-filter-link">Show All Categories</a>
                    </p>
                <?php endif; ?>
                <!-- if the user does not select a category or search keyword -->
                <?php if ($q === '' && $category === ''): ?>
                    <?php if ($has_filters): ?>
                        <p>
                            Showing <strong><?php echo $total_services; ?></strong> filtered
                            result<?php echo $total_services !== 1 ? 's' : ''; ?>
                            <a href="browse-services.php" class="clear-filter-link">Show All Services</a>
                        </p>
                    <?php else: ?>
                        <p>Showing all <strong><?php echo $total_services; ?></strong> active
                            service<?php echo $total_services !== 1 ? 's' : ''; ?></p>
                    <?php endif; ?>
                <?php endif; ?>
            </div>

            <?php if ($error): ?>
                <div class="error-message">
                    <p><?php echo htmlspecialchars($error); ?></p>
                </div>
            <?php elseif (empty($services)): ?>
                <!-- Empty State -->
                <div class="empty-state">
                    <div class="empty-state-icon">🔍</div>
                    <h2>No services found</h2>
                    <p>No services match your search criteria. Try adjusting your filters or search terms.</p>
                    <a href="browse-services.php" class="btn btn-primary">Show All Services</a>
                </div>
            <?php else: ?>

                <!-- Featured Services Section (only on page 1 with no filters) -->
                <?php if (!empty($featured_services)): ?>
                    <section class="featured-section">
                        <h2 class="featured-section-title">⭐ Featured Services</h2>
                        <div class="featured-grid">
                            <?php foreach ($featured_services as $featured): ?>
                                <div class="service-card service-card-featured">
                                    <a href="service-details.php?id=<?php echo htmlspecialchars($featured['service_id']); ?>"
                                        class="service-thumb">
                                        <?php if (!empty($featured['image_1']) && file_exists($featured['image_1'])): ?>
                                            <img src="<?php echo htmlspecialchars($featured['image_1']); ?>"
                                                alt="<?php echo htmlspecialchars($featured['title']); ?>">
                                        <?php else: ?>
                                            <div class="service-thumb-placeholder"><span>No Image</span></div>
                                        <?php endif; ?>
                                        <span class="badge-featured-overlay">★ Featured</span>
                                    </a>
                                    <div class="service-body">
                                        <h3 class="service-title">
                                            <a
                                                href="service-details.php?id=<?php echo htmlspecialchars($featured['service_id']); ?>">
                                                <?php echo htmlspecialchars($featured['title']); ?>
                                            </a>
                                        </h3>
                                        <div class="service-seller">
                                            <?php
                                            $f_photo = $featured['profile_photo'];
                                            $f_initials = strtoupper(substr($featured['first_name'], 0, 1) . substr($featured['last_name'], 0, 1));
                                            ?>
                                            <div class="seller-avatar">
                                                <?php if ($f_photo && file_exists($f_photo)): ?>
                                                    <img src="<?php echo htmlspecialchars($f_photo); ?>" alt="">
                                                <?php else: ?>
                                                    <span class="seller-initials"><?php echo $f_initials; ?></span>
                                                <?php endif; ?>
                                            </div>
                                            <span
                                                class="seller-name"><?php echo htmlspecialchars($featured['first_name'] . ' ' . $featured['last_name']); ?></span>
                                        </div>
                                        <div class="service-meta-row">
                                            <span
                                                class="service-category-badge"><?php echo htmlspecialchars($featured['category']); ?></span>
                                        </div>
                                        <div class="service-footer">
                                            <div class="service-price">
                                                <span class="price-label">Starting at</span>
                                                <span
                                                    class="price-amount">$<?php echo number_format((float) $featured['price'], 2); ?></span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </section>
                <?php endif; ?>
                <!-- Service Grid -->
                <div class="service-grid">
                    <?php foreach ($services as $service): ?>
                        <a href="service-details.php?id=<?php echo htmlspecialchars($service['service_id']); ?>"
                            class="service-card">
                            <!-- Service Image -->
                            <div class="service-thumb">
                                <?php if (!empty($service['image_1']) && file_exists($service['image_1'])): ?>
                                    <img src="<?php echo htmlspecialchars($service['image_1']); ?>"
                                        alt="<?php echo htmlspecialchars($service['title']); ?>">
                                <?php else: ?>
                                    <div class="service-thumb-placeholder">
                                        <span>No Image</span>
                                    </div>
                                <?php endif; ?>

                                <?php if ($service['featured_status'] === 'Yes'): ?>
                                    <span class="badge-featured-overlay">★ Featured</span>
                                <?php endif; ?>
                            </div>

                            <!-- Service Body -->
                            <div class="service-body">
                                <h3 class="service-title">
                                    <?php echo htmlspecialchars($service['title']); ?>
                                </h3>

                                <div class="service-seller">
                                    <?php
                                    $seller_photo = $service['profile_photo'];
                                    $seller_initials = strtoupper(substr($service['first_name'], 0, 1) . substr($service['last_name'], 0, 1));
                                    ?>
                                    <div class="seller-avatar">
                                        <?php if ($seller_photo && file_exists($seller_photo)): ?>
                                            <img src="<?php echo htmlspecialchars($seller_photo); ?>"
                                                alt="<?php echo htmlspecialchars($service['first_name']); ?>">
                                        <?php else: ?>
                                            <span class="seller-initials"><?php echo $seller_initials; ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <span
                                        class="seller-name"><?php echo htmlspecialchars($service['first_name'] . ' ' . $service['last_name']); ?></span>
                                </div>

                                <div class="service-meta-row">
                                    <span class="service-category-badge">
                                        <?php echo htmlspecialchars($service['category']); ?>
                                    </span>
                                    <span class="service-subcategory">
                                        <?php echo htmlspecialchars($service['subcategory']); ?>
                                    </span>
                                </div>

                                <div class="service-footer">
                                    <div class="service-delivery">
                                        <svg class="delivery-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                            stroke-width="2">
                                            <circle cx="12" cy="12" r="10"></circle>
                                            <polyline points="12 6 12 12 16 14"></polyline>
                                        </svg>
                                        <?php echo htmlspecialchars($service['delivery_time']); ?>
                                        day<?php echo $service['delivery_time'] != 1 ? 's' : ''; ?>
                                    </div>
                                    <div class="service-price">
                                        <span class="price-label">Starting at</span>
                                        <span
                                            class="price-amount">$<?php echo number_format((float) $service['price'], 2); ?></span>
                                    </div>
                                </div>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>

                <!-- Pagination -->
                <?php if ($total_pages > 1): ?>
                    <nav class="pagination" aria-label="Service listings pagination">
                        <?php
                        // Build pagination URL
                        function pagination_url($page_num, $base_query)
                        {
                            $query = $base_query !== '' ? $base_query . '&page=' . $page_num : 'page=' . $page_num;
                            return 'browse-services.php?' . $query;
                        }
                        ?>

                        <!-- Previous -->
                        <?php if ($page > 1): ?>
                            <a href="<?php echo pagination_url($page - 1, $base_query); ?>"
                                class="pagination-link pagination-prev">&laquo; Prev</a>
                        <?php else: ?>
                            <span class="pagination-link pagination-prev pagination-disabled">&laquo; Prev</span>
                        <?php endif; ?>

                        <!-- Page Numbers -->
                        <?php
                        // Show max 7 page numbers with ellipsis
                        $range = 2;
                        $show_first = $page > ($range + 2);
                        $show_last = $page < ($total_pages - $range - 1);

                        $start = max(1, $page - $range);
                        $end = min($total_pages, $page + $range);

                        // Adjust start/end if near beginning/end
                        if ($page <= ($range + 1)) {
                            $end = min($total_pages, ($range * 2) + 1);
                        }
                        if ($page >= ($total_pages - $range)) {
                            $start = max(1, $total_pages - ($range * 2));
                        }
                        ?>

                        <?php if ($show_first): ?>
                            <a href="<?php echo pagination_url(1, $base_query); ?>" class="pagination-link">1</a>
                            <?php if ($start > 2): ?>
                                <span class="pagination-ellipsis">…</span>
                            <?php endif; ?>
                        <?php endif; ?>

                        <?php for ($i = $start; $i <= $end; $i++): ?>
                            <?php if ($i === $page): ?>
                                <span class="pagination-link pagination-active"><?php echo $i; ?></span>
                            <?php else: ?>
                                <a href="<?php echo pagination_url($i, $base_query); ?>" class="pagination-link"><?php echo $i; ?></a>
                            <?php endif; ?>
                        <?php endfor; ?>

                        <?php if ($show_last): ?>
                            <?php if ($end < ($total_pages - 1)): ?>
                                <span class="pagination-ellipsis">…</span>
                            <?php endif; ?>
                            <a href="<?php echo pagination_url($total_pages, $base_query); ?>"
                                class="pagination-link"><?php echo $total_pages; ?></a>
                        <?php endif; ?>

                        <!-- Next -->
                        <?php if ($page < $total_pages): ?>
                            <a href="<?php echo pagination_url($page + 1, $base_query); ?>"
                                class="pagination-link pagination-next">Next &raquo;</a>
                        <?php else: ?>
                            <span class="pagination-link pagination-next pagination-disabled">Next &raquo;</span>
                        <?php endif; ?>
                    </nav>
                <?php endif; ?>
            <?php endif; ?>
        </main>
    </div>

    <?php include 'includes/footer.php'; ?>
</body>

</html>