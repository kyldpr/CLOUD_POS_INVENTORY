<?php
// Simple routing logic via URL parameter string
$page = isset($_GET['page']) ? $_GET['page'] : 'pos'; // Default to POS for testing

// Shared mock inventory dataset
$products = [
    [
        'sku' => 'PROD-1029',
        'name' => 'Wireless Mechanical Keyboard',
        'category' => 'Electronics',
        'cost_price' => 50.00,
        'selling_price' => 89.99,
        'stock' => 42,
        'low_stock_threshold' => 10
    ],
    [
        'sku' => 'PROD-1030',
        'name' => 'Ergonomic Wireless Mouse',
        'category' => 'Electronics',
        'cost_price' => 20.00,
        'selling_price' => 45.00,
        'stock' => 5,
        'low_stock_threshold' => 10
    ],
    [
        'sku' => 'PROD-1031',
        'name' => 'USB-C Charging Cable (2m)',
        'category' => 'Accessories',
        'cost_price' => 5.00,
        'selling_price' => 12.50,
        'stock' => 15,
        'low_stock_threshold' => 5
    ]
];

// Mock historical sales data with relative week day logs for the graph engine
$transactions = [
    ['id' => 'TXN-001', 'item' => 'Wireless Mechanical Keyboard', 'qty' => 1, 'cost_price' => 50.00, 'selling_price' => 89.99, 'amount_paid' => 89.99, 'day' => 'Mon', 'created_at' => '2026-07-10'],
    ['id' => 'TXN-002', 'item' => 'Ergonomic Wireless Mouse', 'qty' => 2, 'cost_price' => 20.00, 'selling_price' => 45.00, 'amount_paid' => 50.00, 'day' => 'Tue', 'created_at' => '2026-07-11'],
    ['id' => 'TXN-003', 'item' => 'USB-C Charging Cable (2m)', 'qty' => 4, 'cost_price' => 5.00, 'selling_price' => 12.50, 'amount_paid' => 50.00, 'day' => 'Wed', 'created_at' => '2026-07-12'],
    ['id' => 'TXN-004', 'item' => 'Wireless Mechanical Keyboard', 'qty' => 2, 'cost_price' => 50.00, 'selling_price' => 89.99, 'amount_paid' => 179.98, 'day' => 'Thu', 'created_at' => '2026-07-13'],
    ['id' => 'TXN-005', 'item' => 'Ergonomic Wireless Mouse', 'qty' => 1, 'cost_price' => 20.00, 'selling_price' => 45.00, 'amount_paid' => 0.00, 'day' => 'Fri', 'created_at' => '2026-07-14']
];

// Mock users with created_at and updated_at
$users = [
    ['id' => 1, 'name' => 'Juan Dela Cruz', 'role' => 'Admin', 'status' => 'Active', 'created_at' => '2026-01-15', 'updated_at' => '2026-07-01'],
    ['id' => 2, 'name' => 'Maria Santos', 'role' => 'Manager', 'status' => 'Active', 'created_at' => '2026-02-20', 'updated_at' => '2026-06-28'],
    ['id' => 3, 'name' => 'Ian Reyes', 'role' => 'Employee', 'status' => 'Active', 'created_at' => '2026-03-10', 'updated_at' => '2026-07-05'],
    ['id' => 4, 'name' => 'Anna Lopez', 'role' => 'Employee', 'status' => 'Active', 'created_at' => '2026-04-05', 'updated_at' => '2026-07-02']
];

// Pre-calculate weekly aggregates for Chart.js parsing
$chart_days = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
$sales_data = array_fill_keys($chart_days, 0);
$profit_data = array_fill_keys($chart_days, 0);
$total_collectibles = 0;

foreach ($transactions as $txn) {
    $day = $txn['day'];
    $total_sales = $txn['qty'] * $txn['selling_price'];
    $total_capital = $txn['qty'] * $txn['cost_price'];
    $total_profit = $total_sales - $total_capital;

    if ($txn['amount_paid'] < $total_sales) {
        $total_collectibles += ($total_sales - $txn['amount_paid']);
    }

    if (isset($sales_data[$day])) {
        $sales_data[$day] += $total_sales;
        $profit_data[$day] += $total_profit;
    }
}

// Page labels & colours for visual aid
$page_labels = [
    'pos'          => ['label' => 'POS',        'color' => 'indigo'],
    'dashboard'    => ['label' => 'Dashboard',  'color' => 'purple'],
    'products'     => ['label' => 'Products',   'color' => 'blue'],
    'users'        => ['label' => 'Users',      'color' => 'green'],
    'transactions' => ['label' => 'Transactions', 'color' => 'orange']
];
$current_page_info = $page_labels[$page] ?? ['label' => 'POS', 'color' => 'gray'];

// AJAX detection – only if header is present
$is_ajax = (isset($_GET['ajax']) && $_GET['ajax'] == '1' && isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest');
$ajax_mode = $is_ajax;

// Start output buffering to capture dynamic content
ob_start();
?>
<div id="dynamic-content" class="flex-1 overflow-y-auto pb-20 md:pb-6">
    <?php if ($page === 'pos'): ?>
        <!-- POS PAGE WITH MODAL FOR MOBILE -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 p-4 sm:p-6" id="pos-container">

            <!-- LEFT SIDE: PRODUCT DIRECTORY (Desktop only) -->
            <div class="lg:col-span-2 space-y-4 hidden lg:block">
                <!-- Header with search and barcode side by side -->
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div>
                        <h1 class="font-header text-xl font-bold text-gray-800">Point of Sale</h1>
                        <p class="text-xs text-gray-500">Tap items below to build the active checkout order.</p>
                    </div>
                    <div class="flex flex-col sm:flex-row gap-2 w-full sm:w-auto">
                        <!-- Search input -->
                        <div class="relative w-full sm:w-64">
                            <i class="fa-solid fa-magnifying-glass absolute left-3 top-3 text-gray-400 text-sm"></i>
                            <input type="text" id="pos-search" onkeyup="filterProducts()" placeholder="Search item name or SKU..." class="w-full bg-white pl-9 pr-4 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 transition">
                        </div>
                        <!-- Barcode scanner input (manual) – redesigned -->
                        <div class="relative w-full sm:w-64">
                            <i class="fa-solid fa-qrcode absolute left-3 top-3 text-indigo-500 text-base"></i>
                            <input type="text" id="barcode-scanner" onkeydown="if(event.key==='Enter') handleBarcodeScan()" placeholder="Scan or type SKU (Enter)" class="w-full bg-white pl-9 pr-4 py-2 border-2 border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-indigo-400 transition">
                        </div>
                    </div>
                </div>
                <!-- Product grid -->
                <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-3 sm:get-4" id="product-grid">
                    <?php foreach ($products as $prod): ?>
                        <div onclick="addToCart(<?php echo htmlspecialchars(json_encode($prod)); ?>)" class="product-card bg-white p-4 rounded-xl border border-gray-200 hover:border-indigo-500 shadow-2xs hover:shadow-md cursor-pointer transition flex flex-col justify-between space-y-3 group" data-name="<?php echo strtolower($prod['name']); ?>" data-sku="<?php echo strtolower($prod['sku']); ?>">
                            <div>
                                <div class="text-xs font-semibold text-indigo-600 uppercase tracking-wide"><?php echo $prod['category']; ?></div>
                                <h4 class="font-header font-bold text-gray-800 group-hover:text-indigo-600 transition mt-0.5"><?php echo $prod['name']; ?></h4>
                                <div class="text-xs font-mono text-gray-400 mt-0.5">SKU: <?php echo $prod['sku']; ?></div>
                            </div>
                            <div class="flex items-center justify-between pt-2 border-t border-gray-50">
                                <span class="text-base font-black text-gray-900">₱<?php echo number_format($prod['selling_price'], 2); ?></span>
                                <span class="text-xs font-medium px-2 py-0.5 rounded-sm <?php echo $prod['stock'] > 0 ? 'bg-green-50 text-green-700' : 'bg-red-50 text-red-700'; ?>">
                                    Stock: <?php echo $prod['stock']; ?>
                                </span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- RIGHT SIDE: ACTIVE CHECKOUT MODULE -->
            <div class="lg:col-span-1 bg-white border border-gray-200 rounded-xl flex flex-col justify-between shadow-md h-fit lg:sticky lg:top-6">
                <div class="p-4 bg-gray-50 border-b border-gray-200 flex items-center justify-between rounded-t-xl">
                    <h3 class="font-header font-bold text-gray-700 text-sm uppercase tracking-wider"><i class="fa-solid fa-cart-shopping text-indigo-500 mr-1.5"></i> Active Checkout</h3>
                    <button onclick="clearCart()" class="text-xs text-rose-600 hover:underline font-medium"><i class="fa-solid fa-trash-can mr-1"></i>Clear All</button>
                </div>

                <!-- Cart items list -->
                <div class="p-4 space-y-3 min-h-[160px] max-h-[350px] overflow-y-auto flex flex-col items-center justify-center" id="cart-items">
                    <div id="cart-empty" class="text-center py-10 text-gray-400 space-y-2">
                        <i class="fa-solid fa-basket-shopping text-3xl opacity-40"></i>
                        <p class="text-xs font-medium">Cart is currently empty.<br>Select items above to open receipt processing.</p>
                    </div>
                </div>

                <!-- Mobile "Add Items" & "Scan" buttons -->
                <div class="px-4 pb-2 md:hidden space-y-2">
                    <button onclick="openProductModal()" class="w-full bg-indigo-100 hover:bg-indigo-200 text-indigo-700 font-bold py-2 px-4 rounded-lg text-sm transition flex items-center justify-center space-x-2">
                        <i class="fa-solid fa-plus"></i>
                        <span>Add Items</span>
                    </button>
                    <button onclick="openCameraScanner()" class="w-full bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-2 px-4 rounded-lg text-sm transition flex items-center justify-center space-x-2">
                        <i class="fa-solid fa-camera"></i>
                        <span>Scan Barcode</span>
                    </button>
                </div>

                <!-- Checkout summary -->
                <div class="p-4 bg-gray-50 border-t border-gray-200 space-y-3 rounded-b-xl">
                    <div class="space-y-1.5 text-sm text-gray-600">
                        <div class="flex justify-between"><span>Subtotal:</span><span id="summary-subtotal" class="font-medium text-gray-800">₱0.00</span></div>
                        <div class="flex justify-between text-teal-600 text-xs"><span>Projected Net Profit:</span><span id="summary-profit" class="font-bold">₱0.00</span></div>
                        <div class="flex justify-between text-base font-black text-gray-900 pt-1.5 border-t border-gray-200">
                            <span>Total Bill:</span><span id="summary-total">₱0.00</span>
                        </div>
                    </div>

                    <div class="space-y-1">
                        <label class="block text-xs font-bold text-gray-700 uppercase tracking-wide">Amount Paid by Customer:</label>
                        <div class="relative">
                            <span class="absolute left-3 top-2 text-gray-400 text-sm font-semibold">₱</span>
                            <input type="number" id="customer-cash" oninput="calculatePayment()" placeholder="0.00" step="0.01" min="0" class="w-full bg-white pl-7 pr-3 py-1.5 border border-gray-300 rounded-md text-sm font-bold text-gray-900 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                        </div>
                    </div>

                    <div id="balance-badge-holder" class="pt-1"></div>

                    <!-- Process button with spinner -->
                    <button id="process-btn" onclick="processReceipt()" class="w-full bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-2.5 px-4 rounded-lg shadow-sm text-sm tracking-wide transition flex items-center justify-center space-x-2">
                        <i class="fa-solid fa-circle-check" id="btn-icon"></i>
                        <span id="btn-text">Process Receipt &amp; Pay</span>
                        <i class="fa-solid fa-spinner fa-spin hidden" id="btn-spinner"></i>
                    </button>
                </div>
            </div>
        </div>

        <!-- PRODUCT SELECTOR MODAL -->
        <div id="productSelectorModal" class="fixed inset-0 bg-black/50 z-50 hidden flex items-center justify-center p-4 backdrop-blur-sm">
            <div class="bg-white rounded-xl shadow-2xl w-full max-w-lg max-h-[90vh] flex flex-col overflow-hidden border border-gray-200">
                <div class="p-4 bg-gray-900 text-white flex items-center justify-between rounded-t-xl">
                    <h3 class="font-header font-bold text-sm tracking-wider"><i class="fa-solid fa-cubes mr-2"></i>Select Items</h3>
                    <button onclick="closeProductModal()" class="text-gray-400 hover:text-white"><i class="fa-solid fa-xmark text-lg"></i></button>
                </div>
                <div class="p-3 border-b border-gray-200">
                    <div class="relative">
                        <i class="fa-solid fa-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-sm"></i>
                        <input type="text" id="modal-search" onkeyup="filterModalProducts()" placeholder="Search products..." class="w-full pl-9 pr-4 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 transition">
                    </div>
                </div>
                <div class="flex-1 overflow-y-auto p-3 modal-scroll">
                    <div class="grid grid-cols-2 gap-3" id="modal-product-grid"></div>
                </div>
                <div class="p-3 bg-gray-50 border-t border-gray-200 flex justify-end space-x-2">
                    <button onclick="closeProductModal()" class="bg-white border border-gray-300 hover:bg-gray-100 text-gray-700 font-medium py-2 px-4 rounded-md text-sm transition">Close</button>
                    <button onclick="doneProductSelection()" class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-2 px-4 rounded-md text-sm transition shadow-xs">Done</button>
                </div>
            </div>
        </div>

        <!-- CAMERA SCANNER MODAL (for mobile) -->
        <div id="cameraScannerModal" class="fixed inset-0 bg-black/80 z-50 hidden flex items-center justify-center p-4">
            <div class="bg-white rounded-xl shadow-2xl w-full max-w-md overflow-hidden border border-gray-200">
                <div class="p-4 bg-gray-900 text-white flex items-center justify-between rounded-t-xl">
                    <h3 class="font-header font-bold text-sm tracking-wider"><i class="fa-solid fa-camera mr-2"></i>Scan Barcode</h3>
                    <button onclick="closeCameraScanner()" class="text-gray-400 hover:text-white"><i class="fa-solid fa-xmark text-lg"></i></button>
                </div>
                <div class="p-4">
                    <div id="reader" style="width:100%;"></div>
                </div>
                <div class="p-3 bg-gray-50 border-t border-gray-200 flex justify-end">
                    <button onclick="closeCameraScanner()" class="bg-white border border-gray-300 hover:bg-gray-100 text-gray-700 font-medium py-2 px-4 rounded-md text-sm transition">Cancel</button>
                </div>
            </div>
        </div>

        <script>
            // POS-specific script uses global productsData
            var cart = [];
            var tempCart = [];

            // ---- BARCODE SCANNER (manual) ----
            function handleBarcodeScan() {
                var input = document.getElementById('barcode-scanner');
                var sku = input.value.trim();
                if (!sku) return;
                var product = productsData.find(p => p.sku.toLowerCase() === sku.toLowerCase());
                if (product) {
                    addToCart(product);
                    input.value = '';
                } else {
                    alert('Product with SKU "' + sku + '" not found.');
                }
            }

            // ---- CAMERA SCANNER (mobile) ----
            var html5QrCode = null;

            function openCameraScanner() {
                var modal = document.getElementById('cameraScannerModal');
                modal.classList.remove('hidden');

                // Ensure the reader container has a minimum height
                var reader = document.getElementById('reader');
                if (reader) {
                    reader.style.minHeight = '300px';
                    reader.style.height = 'auto';
                }

                // Wait for modal to render before starting scanner
                setTimeout(function() {
                    if (typeof Html5Qrcode === 'undefined') {
                        alert('Barcode scanner library not loaded. Please check your internet connection.');
                        closeCameraScanner();
                        return;
                    }

                    // Stop any previous scanner instance
                    if (html5QrCode) {
                        html5QrCode.stop().then(function() {
                            html5QrCode.clear();
                            html5QrCode = null;
                            startScanner();
                        }).catch(function(err) {
                            console.warn('Error stopping previous scanner:', err);
                            html5QrCode = null;
                            startScanner();
                        });
                    } else {
                        startScanner();
                    }
                }, 300);
            }

            function startScanner() {
                try {
                    html5QrCode = new Html5Qrcode("reader");
                    html5QrCode.start(
                        { facingMode: "environment" },
                        {
                            fps: 10,
                            qrbox: { width: 250, height: 250 }
                        },
                        onScanSuccess,
                        onScanError
                    ).catch(function(err) {
                        console.error('Camera start error:', err);
                        alert('Unable to access camera. Please grant permission and try again.');
                        closeCameraScanner();
                    });
                } catch (e) {
                    console.error('Scanner initialization error:', e);
                    alert('Failed to start scanner. Please try again.');
                    closeCameraScanner();
                }
            }

            function onScanSuccess(decodedText, decodedResult) {
                var sku = decodedText.trim();
                var product = productsData.find(p => p.sku.toLowerCase() === sku.toLowerCase());
                if (product) {
                    addToCart(product);
                    closeCameraScanner();
                } else {
                    alert('Product with SKU "' + sku + '" not found.');
                    // Optionally continue scanning
                }
            }

            function onScanError(errorMessage) {
                // ignore, we keep scanning
            }

            function closeCameraScanner() {
                var modal = document.getElementById('cameraScannerModal');
                modal.classList.add('hidden');
                if (html5QrCode) {
                    html5QrCode.stop().then(function() {
                        html5QrCode.clear();
                        html5QrCode = null;
                    }).catch(function(err) {
                        console.log(err);
                        html5QrCode = null;
                    });
                }
            }

            // ---- FILTER PRODUCTS ----
            function filterProducts() {
                const query = document.getElementById('pos-search').value.toLowerCase();
                const cards = document.querySelectorAll('#product-grid .product-card');
                cards.forEach(card => {
                    const name = card.getAttribute('data-name');
                    const sku = card.getAttribute('data-sku');
                    card.style.display = (name.includes(query) || sku.includes(query)) ? "flex" : "none";
                });
            }

            // ---- CART FUNCTIONS ----
            function addToCart(product) {
                const existingItem = cart.find(item => item.sku === product.sku);
                if (existingItem) { existingItem.qty += 1; } else {
                    cart.push({
                        sku: product.sku,
                        name: product.name,
                        selling_price: parseFloat(product.selling_price),
                        cost_price: parseFloat(product.cost_price),
                        qty: 1
                    });
                }
                renderCart();
            }

            function updateQty(sku, change) {
                const item = cart.find(i => i.sku === sku);
                if (item) {
                    item.qty += change;
                    if (item.qty <= 0) { cart = cart.filter(i => i.sku !== sku); }
                    renderCart();
                }
            }

            function clearCart() {
                cart = [];
                document.getElementById('customer-cash').value = '';
                renderCart();
            }

            function renderCart() {
                const container = document.getElementById('cart-items');
                if (!container) {
                    console.warn('Cart container not found');
                    return;
                }
                const emptyState = document.getElementById('cart-empty');
                // Remove existing cart rows
                container.querySelectorAll('.cart-row').forEach(row => row.remove());

                if (cart.length === 0) {
                    if (emptyState) emptyState.style.display = "block";
                    document.getElementById('summary-subtotal').innerText = "₱0.00";
                    document.getElementById('summary-profit').innerText = "₱0.00";
                    document.getElementById('summary-total').innerText = "₱0.00";
                    document.getElementById('balance-badge-holder').innerHTML = '';
                    return;
                }

                if (emptyState) emptyState.style.display = "none";
                let subtotal = 0, totalProfit = 0;

                cart.forEach(item => {
                    const rowTotal = item.qty * item.selling_price;
                    subtotal += rowTotal;
                    totalProfit += (rowTotal - (item.qty * item.cost_price));

                    const div = document.createElement('div');
                    div.className = "cart-row flex items-center justify-between p-3 bg-gray-50 border border-gray-100 rounded-xl space-x-2 w-full";
                    div.innerHTML = `
                        <div class="flex-1 min-w-0">
                            <div class="text-xs font-bold text-gray-800 truncate">${item.name}</div>
                            <div class="text-[10px] font-mono text-gray-400 mt-0.5">₱${item.selling_price.toFixed(2)}/unit</div>
                        </div>
                        <div class="flex items-center space-x-2">
                            <button onclick="updateQty('${item.sku}', -1)" class="w-6 h-6 rounded-full bg-gray-200 hover:bg-gray-300 flex items-center justify-center text-xs font-bold text-gray-700">-</button>
                            <span class="text-sm font-bold text-gray-900 w-5 text-center">${item.qty}</span>
                            <button onclick="updateQty('${item.sku}', 1)" class="w-6 h-6 rounded-full bg-gray-200 hover:bg-gray-300 flex items-center justify-center text-xs font-bold text-gray-700">+</button>
                        </div>
                        <div class="text-right font-black text-sm text-gray-900 w-20">₱${rowTotal.toFixed(2)}</div>
                    `;
                    container.appendChild(div);
                });

                document.getElementById('summary-subtotal').innerText = `₱${subtotal.toFixed(2)}`;
                document.getElementById('summary-profit').innerText = `₱${totalProfit.toFixed(2)}`;
                document.getElementById('summary-total').innerText = `₱${subtotal.toFixed(2)}`;
                calculatePayment();
            }

            function calculatePayment() {
                if (cart.length === 0) return;
                let totalBill = 0;
                cart.forEach(item => totalBill += (item.qty * item.selling_price));

                const cashInput = document.getElementById('customer-cash').value;
                const cashPaid = cashInput ? parseFloat(cashInput) : 0;
                const badgeHolder = document.getElementById('balance-badge-holder');

                if (cashInput === '') { badgeHolder.innerHTML = ''; return; }
                const difference = totalBill - cashPaid;

                if (difference > 0) {
                    badgeHolder.innerHTML = `<div class="p-2.5 bg-rose-50 border border-rose-200 text-rose-800 rounded-lg text-xs font-semibold flex items-center space-x-2"><i class="fa-solid fa-circle-exclamation text-rose-500 text-sm"></i><div>Short Payment! Owed: <span class="font-black">₱${difference.toFixed(2)}</span></div></div>`;
                } else if (difference < 0) {
                    badgeHolder.innerHTML = `<div class="p-2.5 bg-green-50 border border-green-200 text-green-800 rounded-lg text-xs font-semibold flex items-center space-x-2"><i class="fa-solid fa-coins text-green-500 text-sm"></i><div>Change Due: <span class="font-black">₱${Math.abs(difference).toFixed(2)}</span></div></div>`;
                } else {
                    badgeHolder.innerHTML = `<div class="p-2.5 bg-teal-50 border border-teal-200 text-teal-800 rounded-lg text-xs font-semibold flex items-center space-x-2"><i class="fa-solid fa-circle-check text-teal-500 text-sm"></i><div>Exact payment fully provided.</div></div>`;
                }
            }

            // ---- MODAL FUNCTIONS ----
            function openProductModal() {
                tempCart = cart.map(item => ({ ...item }));
                renderModalProducts();
                document.getElementById('productSelectorModal').classList.remove('hidden');
                document.getElementById('modal-search').value = '';
                filterModalProducts();
            }

            function closeProductModal() {
                document.getElementById('productSelectorModal').classList.add('hidden');
            }

            function renderModalProducts() {
                const grid = document.getElementById('modal-product-grid');
                grid.innerHTML = '';
                productsData.forEach(prod => {
                    const existing = tempCart.find(item => item.sku === prod.sku);
                    const qty = existing ? existing.qty : 0;
                    const card = document.createElement('div');
                    card.className = 'bg-white p-4 rounded-xl border border-gray-200 shadow-sm hover:shadow-md hover:border-indigo-500 cursor-pointer transition flex flex-col';
                    card.setAttribute('data-sku', prod.sku);
                    card.setAttribute('data-name', prod.name.toLowerCase());
                    card.innerHTML = `
                        <div class="text-xs font-semibold text-indigo-600 uppercase tracking-wide">${prod.category}</div>
                        <div class="font-header font-bold text-sm text-gray-800 truncate">${prod.name}</div>
                        <div class="text-xs font-mono text-gray-400">₱${prod.selling_price.toFixed(2)}</div>
                        <div class="flex items-center justify-between mt-2 pt-2 border-t border-gray-100">
                            <span class="text-xs font-medium ${prod.stock > 0 ? 'text-green-600' : 'text-red-600'}">Stock: ${prod.stock}</span>
                            <div class="flex items-center space-x-1">
                                <button onclick="event.stopPropagation(); modalUpdateQty('${prod.sku}', -1)" class="w-6 h-6 rounded-full bg-gray-200 hover:bg-gray-300 flex items-center justify-center text-xs font-bold">-</button>
                                <span class="text-sm font-bold w-5 text-center" id="modal-qty-${prod.sku}">${qty}</span>
                                <button onclick="event.stopPropagation(); modalUpdateQty('${prod.sku}', 1)" class="w-6 h-6 rounded-full bg-gray-200 hover:bg-gray-300 flex items-center justify-center text-xs font-bold">+</button>
                            </div>
                        </div>
                    `;
                    card.addEventListener('click', function(e) {
                        if (e.target.closest('button')) return;
                        modalUpdateQty(prod.sku, 1);
                    });
                    grid.appendChild(card);
                });
            }

            function modalUpdateQty(sku, change) {
                const prod = productsData.find(p => p.sku === sku);
                if (!prod) return;
                let item = tempCart.find(i => i.sku === sku);
                if (item) {
                    item.qty += change;
                    if (item.qty <= 0) {
                        tempCart = tempCart.filter(i => i.sku !== sku);
                    }
                } else if (change > 0) {
                    tempCart.push({
                        sku: prod.sku,
                        name: prod.name,
                        selling_price: parseFloat(prod.selling_price),
                        cost_price: parseFloat(prod.cost_price),
                        qty: 1
                    });
                }
                const qtySpan = document.getElementById(`modal-qty-${sku}`);
                if (qtySpan) {
                    const updated = tempCart.find(i => i.sku === sku);
                    qtySpan.textContent = updated ? updated.qty : 0;
                }
            }

            function filterModalProducts() {
                const query = document.getElementById('modal-search').value.toLowerCase();
                const cards = document.querySelectorAll('#modal-product-grid > div');
                cards.forEach(card => {
                    const name = card.getAttribute('data-name');
                    const sku = card.getAttribute('data-sku');
                    card.style.display = (name.includes(query) || sku.includes(query)) ? "flex" : "none";
                });
            }

            function doneProductSelection() {
                cart = tempCart.map(item => ({ ...item }));
                renderCart();
                closeProductModal();
            }

            // ---- RECEIPT MODAL ----
            function openReceiptModal(receiptHTML) {
                document.getElementById('receiptModalContent').innerHTML = receiptHTML;
                document.getElementById('receiptModal').classList.remove('hidden');
            }

            function closeReceiptModal() {
                document.getElementById('receiptModal').classList.add('hidden');
                clearCart();
                resetButton();
                document.getElementById('customer-cash').value = '';
                document.getElementById('balance-badge-holder').innerHTML = '';
            }

            function printReceipt() {
                window.print();
            }

            // ---- PROCESS RECEIPT ----
            function processReceipt() {
                if (cart.length === 0) {
                    alert('Cart is empty. Please add items.');
                    return;
                }
                const btn = document.getElementById('process-btn');
                const icon = document.getElementById('btn-icon');
                const spinner = document.getElementById('btn-spinner');
                const text = document.getElementById('btn-text');

                btn.disabled = true;
                icon.classList.add('hidden');
                spinner.classList.remove('hidden');
                text.textContent = 'Processing...';

                setTimeout(() => {
                    const receiptHTML = generateReceiptHTML();
                    openReceiptModal(receiptHTML);
                    btn.disabled = false;
                    icon.classList.remove('hidden');
                    spinner.classList.add('hidden');
                    text.textContent = 'Process Receipt & Pay';
                }, 300);
            }

            function resetButton() {
                const btn = document.getElementById('process-btn');
                const icon = document.getElementById('btn-icon');
                const spinner = document.getElementById('btn-spinner');
                const text = document.getElementById('btn-text');
                btn.disabled = false;
                icon.classList.remove('hidden');
                spinner.classList.add('hidden');
                text.textContent = 'Process Receipt & Pay';
            }

            function generateReceiptHTML() {
                const storeName = 'CLOUDSPACEPH INVENTORY';
                const date = new Date().toLocaleString();
                let subtotal = 0;
                let itemsHTML = '';
                cart.forEach(item => {
                    const lineTotal = item.qty * item.selling_price;
                    subtotal += lineTotal;
                    itemsHTML += `
                        <tr>
                            <td style="padding:4px 0;">${item.name} (x${item.qty})</td>
                            <td style="padding:4px 0; text-align:right;">₱${lineTotal.toFixed(2)}</td>
                        </tr>
                    `;
                });
                const tax = subtotal * 0.12;
                const total = subtotal + tax;

                return `
                    <style>
                        .receipt-print { font-family: 'Courier New', monospace; width: 100%; max-width: 300px; margin: 0 auto; }
                        .receipt-print h2 { text-align: center; margin: 0 0 10px 0; }
                        .receipt-print hr { border: 1px dashed #333; }
                        .receipt-print table { width: 100%; }
                        .receipt-print .totals { margin-top: 10px; }
                        .receipt-print .totals td { padding: 4px 0; }
                        .receipt-print .total-line { border-top: 1px solid #333; font-weight: bold; }
                        .receipt-print .footer { text-align: center; margin-top: 20px; font-size: 12px; }
                        @media print {
                            body * { visibility: hidden; }
                            #receiptModal, #receiptModal * { visibility: visible; }
                            #receiptModal { position: absolute; left: 0; top: 0; width: 100%; background: white; padding: 20px; }
                            .no-print { display: none !important; }
                        }
                    </style>
                    <div class="receipt-print">
                        <h2>${storeName}</h2>
                        <p style="text-align:center; font-size:12px;">${date}</p>
                        <hr>
                        <table>
                            <thead><tr><th>Item</th><th style="text-align:right;">Amount</th></tr></thead>
                            <tbody>
                                ${itemsHTML}
                            </tbody>
                        </table>
                        <hr>
                        <table class="totals">
                            <tr><td>Subtotal</td><td style="text-align:right;">₱${subtotal.toFixed(2)}</td></tr>
                            <tr><td>Tax (12%)</td><td style="text-align:right;">₱${tax.toFixed(2)}</td></tr>
                            <tr class="total-line"><td>TOTAL</td><td style="text-align:right;">₱${total.toFixed(2)}</td></tr>
                        </table>
                        <div class="footer">Thank you for your purchase!</div>
                    </div>
                `;
            }

            // Initialize
            renderCart();
        </script>
    <?php elseif ($page === 'dashboard'): ?>
        <!-- Dashboard -->
        <main class="p-4 sm:p-6 space-y-6">
            <div>
                <h1 class="font-header text-2xl font-bold text-gray-800">Dashboard Overview</h1>
                <p class="text-sm text-gray-500">Quick statistics of your inventory health.</p>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-5">
                <div class="bg-white p-5 rounded-xl border border-gray-200 shadow-md flex items-center space-x-4">
                    <div class="p-3 bg-indigo-100 text-indigo-600 rounded-lg w-12 h-12 flex items-center justify-center"><i class="fa-solid fa-box text-2xl"></i></div>
                    <div><p class="text-sm text-gray-500 font-medium">Total Products</p><p class="text-2xl font-bold text-gray-800">3</p></div>
                </div>
                <div class="bg-white p-5 rounded-xl border border-gray-200 shadow-md flex items-center space-x-4">
                    <div class="p-3 bg-emerald-100 text-emerald-600 rounded-lg w-12 h-12 flex items-center justify-center"><i class="fa-solid fa-hand-holding-dollar text-2xl"></i></div>
                    <div><p class="text-sm text-gray-500 font-medium">Total Gross Sales</p><p class="text-2xl font-bold text-gray-800">₱<?php echo number_format(array_sum($sales_data), 2); ?></p></div>
                </div>
                <div class="bg-white p-5 rounded-xl border border-gray-200 shadow-md flex items-center space-x-4">
                    <div class="p-3 bg-teal-100 text-teal-600 rounded-lg w-12 h-12 flex items-center justify-center"><i class="fa-solid fa-chart-line text-2xl"></i></div>
                    <div><p class="text-sm text-gray-500 font-medium">Net Profit</p><p class="text-2xl font-bold text-gray-800 text-teal-600">₱<?php echo number_format(array_sum($profit_data), 2); ?></p></div>
                </div>
                <div class="bg-white p-5 rounded-xl border border-gray-200 shadow-md flex items-center space-x-4">
                    <div class="p-3 bg-orange-100 text-orange-600 rounded-lg w-12 h-12 flex items-center justify-center"><i class="fa-solid fa-circle-exclamation text-2xl"></i></div>
                    <div><p class="text-sm text-gray-500 font-medium">Collectibles</p><p class="text-2xl font-bold text-gray-800 text-orange-600">₱<?php echo number_format($total_collectibles, 2); ?></p></div>
                </div>
            </div>

            <div class="bg-white p-4 sm:p-6 rounded-xl border border-gray-200 shadow-md">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="font-header text-lg font-bold text-gray-800">Weekly Business Performance</h3>
                    <button onclick="openCalendarModal('weeklyChart')" class="text-indigo-500 hover:text-indigo-700 transition text-sm flex items-center gap-1.5 bg-indigo-50 hover:bg-indigo-100 px-3 py-1.5 rounded-full border border-indigo-200">
                        <i class="fa-regular fa-calendar-days"></i>
                        <span class="text-xs font-medium hidden sm:inline">Filter by date</span>
                    </button>
                </div>
                <div class="relative w-full h-64 sm:h-80"><canvas id="weeklyPerformanceChart"></canvas></div>
            </div>

            <div class="bg-white rounded-xl border border-gray-200 shadow-lg">
                <div class="px-6 py-4 border-b border-gray-200 flex items-center space-x-2">
                    <i class="fa-solid fa-receipt text-indigo-500"></i>
                    <h3 class="font-header text-lg font-bold text-gray-800">Recent Transactions</h3>
                </div>
                <div class="overflow-x-auto no-scrollbar">
                    <table class="w-full text-left border-collapse min-w-[700px]">
                        <thead class="sticky top-0 z-10 bg-gray-50">
                            <tr class="bg-gray-50 text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                <th class="px-4 py-3 border-b border-gray-200">Item</th>
                                <th class="px-4 py-3 border-b border-gray-200">Date</th>
                                <th class="px-4 py-3 border-b border-gray-200">Qty</th>
                                <th class="px-4 py-3 border-b border-gray-200">Total Bill</th>
                                <th class="px-4 py-3 border-b border-gray-200">Amount Paid</th>
                                <th class="px-4 py-3 border-b border-gray-200">Balance Due Status</th>
                                <th class="px-4 py-3 border-b border-gray-200">Total Net Profit</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 text-sm text-gray-700">
                            <?php foreach ($transactions as $txn):
                                $total_bill = $txn['qty'] * $txn['selling_price'];
                                $total_capital = $txn['qty'] * $txn['cost_price'];
                                $total_profit = $total_bill - $total_capital;
                                $balance_owed = $total_bill - $txn['amount_paid'];
                            ?>
                                <tr>
                                    <td class="px-4 py-4 font-medium text-gray-900"><?php echo htmlspecialchars($txn['item']); ?></td>
                                    <td class="px-4 py-4 text-gray-500 text-xs font-mono"><?php echo $txn['created_at']; ?></td>
                                    <td class="px-4 py-4 text-gray-600 font-mono"><?php echo $txn['qty']; ?></td>
                                    <td class="px-4 py-4 font-semibold">₱<?php echo number_format($total_bill, 2); ?></td>
                                    <td class="px-4 py-4 text-gray-700">₱<?php echo number_format($txn['amount_paid'], 2); ?></td>
                                    <td class="px-4 py-4">
                                        <?php if ($balance_owed > 0): ?>
                                            <span class="inline-flex items-center px-2 py-1 text-xs font-semibold rounded-md bg-rose-50 text-rose-700 border border-rose-200">Owed: ₱<?php echo number_format($balance_owed, 2); ?></span>
                                        <?php else: ?>
                                            <span class="inline-flex items-center px-2 py-1 text-xs font-semibold rounded-md bg-teal-50 text-teal-700 border border-teal-200">Fully Settled</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-4 py-4 text-teal-600 font-bold font-mono">₱<?php echo number_format($total_profit, 2); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </main>

        <!-- Dashboard Chart Script -->
        <script>
            function initWeeklyChart() {
                const canvas = document.getElementById('weeklyPerformanceChart');
                if (!canvas) return;
                // Destroy any existing chart on this canvas
                const existingChart = Chart.getChart('weeklyPerformanceChart');
                if (existingChart) existingChart.destroy();

                new Chart(canvas.getContext('2d'), {
                    type: 'bar',
                    data: {
                        labels: <?php echo json_encode(array_keys($sales_data)); ?>,
                        datasets: [
                            { label: 'Gross Sales (₱)', data: <?php echo json_encode(array_values($sales_data)); ?>, backgroundColor: 'rgba(79, 70, 229, 0.85)', borderRadius: 6 },
                            { label: 'Net Profit (₱)', data: <?php echo json_encode(array_values($profit_data)); ?>, backgroundColor: 'rgba(13, 148, 136, 0.85)', borderRadius: 6 }
                        ]
                    },
                    options: { responsive: true, maintainAspectRatio: false }
                });
            }
            document.addEventListener('DOMContentLoaded', initWeeklyChart);
        </script>

    <?php elseif ($page === 'products'): ?>
        <?php
            $total_products = count($products);
            $total_stock = array_sum(array_column($products, 'stock'));
            $product_names = array_column($products, 'name');
            $product_stocks = array_column($products, 'stock');
        ?>
        <!-- Products with pagination and category pills -->
        <main class="p-4 sm:p-6 space-y-6">
            <div>
                <h1 class="font-header text-2xl font-bold text-gray-800">Product Management</h1>
                <p class="text-sm text-gray-500">Add, modify, or remove inventory records instantly.</p>
            </div>

            <!-- Stats Cards -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div class="bg-white p-5 rounded-xl border border-gray-200 shadow-md flex items-center space-x-4">
                    <div class="p-3 bg-blue-100 text-blue-600 rounded-lg w-12 h-12 flex items-center justify-center"><i class="fa-solid fa-box text-2xl"></i></div>
                    <div>
                        <p class="text-sm text-gray-500 font-medium">Total Products</p>
                        <p class="text-2xl font-bold text-gray-800" id="total-products-count"><?php echo $total_products; ?></p>
                    </div>
                </div>
                <div class="bg-white p-5 rounded-xl border border-gray-200 shadow-md flex items-center space-x-4">
                    <div class="p-3 bg-emerald-100 text-emerald-600 rounded-lg w-12 h-12 flex items-center justify-center"><i class="fa-solid fa-cubes text-2xl"></i></div>
                    <div>
                        <p class="text-sm text-gray-500 font-medium">Total Stock</p>
                        <p class="text-2xl font-bold text-gray-800" id="total-stock-count"><?php echo $total_stock; ?></p>
                    </div>
                </div>
            </div>

            <div class="mb-4">
                <div class="flex flex-col sm:flex-row gap-3 items-center">
                    <div class="relative w-full sm:flex-1">
                        <i class="fa-solid fa-magnifying-glass absolute left-3.5 top-1/2 -translate-y-1/2 text-gray-400 text-sm"></i>
                        <input type="text" id="productSearch" onkeyup="filterTable('productSearch', 'productTable', 'productPagination')" placeholder="Search products..." class="w-full pl-10 pr-4 py-2.5 bg-white border border-gray-200 rounded-xl text-sm focus:outline-hidden focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 transition-all">
                    </div>
                    <div class="flex flex-col sm:flex-row gap-2 w-full sm:w-auto">
                        <button id="addProductBtn" class="bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-bold py-2.5 px-5 rounded-xl tracking-wide transition shadow-md hover:shadow-lg w-full sm:w-auto flex items-center justify-center space-x-2 shrink-0">
                            <i class="fa-solid fa-plus"></i>
                            <span>Add Product</span>
                        </button>
                        <button onclick="exportAllBarcodes()" class="bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-bold py-2.5 px-5 rounded-xl tracking-wide transition shadow-md hover:shadow-lg w-full sm:w-auto flex items-center justify-center space-x-2 shrink-0">
                            <i class="fa-solid fa-barcode"></i>
                            <span>Export Barcodes</span>
                        </button>
                    </div>
                </div>
                <!-- PILL FILTERS for Categories -->
                <div id="productFilters" class="mt-3 flex flex-wrap gap-2">
                    <?php
                    $categories = array_unique(array_column($products, 'category'));
                    foreach ($categories as $cat):
                    ?>
                        <button class="filter-pill product-pill px-4 py-2 text-xs font-semibold rounded-full border-2 border-gray-300 bg-white text-gray-700 hover:bg-gray-100 transition flex items-center gap-2" data-filter="category" data-value="<?php echo htmlspecialchars($cat); ?>" onclick="togglePill(this, 'productTable', 'productPagination')">
                            <i class="fa-regular fa-circle text-gray-400 text-xs"></i>
                            <span><?php echo htmlspecialchars($cat); ?></span>
                        </button>
                    <?php endforeach; ?>
                    <!-- "All" pill -->
                    <button class="filter-pill product-pill px-4 py-2 text-xs font-semibold rounded-full border-2 border-blue-600 bg-blue-600 text-white shadow-md flex items-center gap-2 active" data-filter="all" data-value="all" onclick="togglePill(this, 'productTable', 'productPagination')">
                        <i class="fa-regular fa-circle-dot text-white text-xs"></i>
                        <span>All</span>
                    </button>
                </div>
            </div>
            <!-- Table -->
            <div class="bg-white rounded-xl border border-gray-200 shadow-lg">
                <div class="px-6 py-4 border-b border-gray-200 flex items-center space-x-2">
                    <i class="fa-solid fa-box text-indigo-500"></i>
                    <h3 class="font-header text-lg font-bold text-gray-800">Product List</h3>
                </div>
                <div class="overflow-x-auto no-scrollbar">
                    <table id="productTable" class="w-full text-left border-collapse min-w-[650px]">
                        <thead class="sticky top-0 z-10 bg-gray-50">
                            <tr class="bg-gray-50 text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                <th class="px-6 py-3 border-b border-gray-200">SKU</th>
                                <th class="px-6 py-3 border-b border-gray-200">Product Name</th>
                                <th class="px-6 py-3 border-b border-gray-200">Category</th>
                                <th class="px-6 py-3 border-b border-gray-200">Item Cost</th>
                                <th class="px-6 py-3 border-b border-gray-200">Selling Price</th>
                                <th class="px-6 py-3 border-b border-gray-200">Stock Level</th>
                                <th class="px-6 py-3 border-b border-gray-200">Status</th>
                                <th class="px-6 py-3 border-b border-gray-200 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 text-sm text-gray-700">
                            <?php foreach ($products as $prod): ?>
                                <tr id="row-<?php echo $prod['sku']; ?>" data-category="<?php echo htmlspecialchars($prod['category']); ?>">
                                    <td class="px-6 py-4 font-mono text-xs text-gray-500"><?php echo $prod['sku']; ?></td>
                                    <td class="px-6 py-4 font-header font-medium text-gray-900 product-name"><?php echo $prod['name']; ?></td>
                                    <td class="px-6 py-4 text-gray-500 product-category"><?php echo $prod['category']; ?></td>
                                    <td class="px-6 py-4 product-cost">₱<?php echo number_format($prod['cost_price'], 2); ?></td>
                                    <td class="px-6 py-4 product-price">₱<?php echo number_format($prod['selling_price'], 2); ?></td>
                                    <td class="px-6 py-4 font-bold text-gray-800"><?php echo $prod['stock']; ?> <span class="text-xs text-gray-400 font-normal">pcs</span></td>
                                    <td class="px-6 py-4">
                                        <?php 
                                        $is_low = $prod['stock'] <= $prod['low_stock_threshold'];
                                        echo $prod['stock'] == 0 
                                            ? '<span class="px-2 py-0.5 text-xs font-bold rounded bg-red-100 text-red-800">Out of Stock</span>' 
                                            : ($is_low ? '<span class="px-2 py-0.5 text-xs font-bold rounded bg-amber-100 text-amber-800">Low Stock</span>' : '<span class="px-2 py-0.5 text-xs font-bold rounded bg-green-100 text-green-800">Healthy</span>'); 
                                        ?>
                                    </td>
                                    <td class="px-6 py-4 text-sm text-right space-x-2 whitespace-nowrap">
                                        <button onclick="openEditProductModal('<?php echo $prod['sku']; ?>')" class="text-indigo-600 hover:text-indigo-900 bg-indigo-50 hover:bg-indigo-100 font-medium rounded-md px-2.5 py-1.5 transition text-xs">Edit</button>
                                        <button onclick="deleteProduct('<?php echo $prod['sku']; ?>')" class="text-rose-600 hover:text-rose-900 bg-rose-50 hover:bg-rose-100 font-medium rounded-md px-2.5 py-1.5 transition text-xs">Delete</button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <!-- Pagination controls for Products -->
            <div id="productPagination" class="mt-4 flex justify-center"></div>

            <!-- Bar Chart: Product Stock Levels -->
            <div class="bg-white p-4 sm:p-6 rounded-xl border border-gray-200 shadow-md mt-6">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="font-header text-lg font-bold text-gray-800">Current Stock Levels</h3>
                    <button onclick="openCalendarModal('stockChart')" class="text-indigo-500 hover:text-indigo-700 transition text-sm flex items-center gap-1.5 bg-indigo-50 hover:bg-indigo-100 px-3 py-1.5 rounded-full border border-indigo-200">
                        <i class="fa-regular fa-calendar-days"></i>
                        <span class="text-xs font-medium hidden sm:inline">Filter by date</span>
                    </button>
                </div>
                <div class="relative w-full h-64 sm:h-80">
                    <canvas id="productStockChart"></canvas>
                </div>
            </div>

            <!-- Schedule Calendar -->
            <div class="bg-white p-4 sm:p-6 rounded-xl border border-gray-200 shadow-md mt-6">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="font-header text-lg font-bold text-gray-800">Schedule Calendar</h3>
                    <div class="flex items-center gap-2">
                        <button onclick="changeMonth(-1)" class="bg-gray-200 hover:bg-gray-300 text-gray-700 font-bold py-1 px-3 rounded-md text-sm">&lt;</button>
                        <span id="calendarMonthYear" class="font-semibold text-gray-700"></span>
                        <button onclick="changeMonth(1)" class="bg-gray-200 hover:bg-gray-300 text-gray-700 font-bold py-1 px-3 rounded-md text-sm">&gt;</button>
                    </div>
                </div>
                <div id="calendarGrid" class="grid grid-cols-7 gap-1 text-center">
                    <!-- days of week will be injected by JS -->
                </div>
                <!-- Event details panel -->
                <div id="eventDetails" class="mt-4 p-3 bg-gray-50 rounded-lg border border-gray-200 min-h-[60px] hidden">
                    <div class="flex justify-between items-center mb-2">
                        <span class="font-semibold text-gray-700">Events for <span id="selectedDateDisplay"></span></span>
                        <button onclick="clearEventDetails()" class="text-gray-400 hover:text-gray-600 text-sm">✕</button>
                    </div>
                    <div id="eventList" class="space-y-1"></div>
                </div>
            </div>
        </main>

        <script>
            // ---- CALENDAR EVENTS (mock data) ----
            var calendarEvents = {
                '2026-07-15': ['Restock keyboards', 'Meeting with supplier'],
                '2026-07-20': ['Inventory audit']
            };

            var currentMonth = new Date().getMonth();
            var currentYear = new Date().getFullYear();

            function renderCalendar(month, year) {
                const grid = document.getElementById('calendarGrid');
                if (!grid) return;
                grid.innerHTML = '';
                // Header days
                ['Sun','Mon','Tue','Wed','Thu','Fri','Sat'].forEach(day => {
                    const div = document.createElement('div');
                    div.className = 'font-bold text-gray-600 py-2';
                    div.textContent = day;
                    grid.appendChild(div);
                });

                const firstDay = new Date(year, month, 1).getDay();
                const daysInMonth = new Date(year, month + 1, 0).getDate();

                // Blank cells
                for (let i = 0; i < firstDay; i++) {
                    const blank = document.createElement('div');
                    blank.className = 'py-2';
                    grid.appendChild(blank);
                }

                for (let day = 1; day <= daysInMonth; day++) {
                    const cell = document.createElement('div');
                    const dateStr = year + '-' + String(month + 1).padStart(2, '0') + '-' + String(day).padStart(2, '0');
                    const events = calendarEvents[dateStr] || [];
                    const hasEvent = events.length > 0;
                    cell.className = `py-2 border border-gray-200 rounded-lg cursor-pointer hover:bg-indigo-50 transition relative ${hasEvent ? 'has-event' : ''}`;
                    cell.innerHTML = `
                        <div class="font-medium">${day}</div>
                        ${hasEvent ? `<div class="absolute top-0 right-0 w-2 h-2 bg-green-500 rounded-full m-1"></div>` : ''}
                    `;
                    cell.addEventListener('click', function() {
                        showEventDetails(dateStr);
                    });
                    grid.appendChild(cell);
                }

                const monthYear = document.getElementById('calendarMonthYear');
                if (monthYear) monthYear.textContent = new Date(year, month).toLocaleString('en', { month: 'long', year: 'numeric' });
            }

            function changeMonth(delta) {
                currentMonth += delta;
                if (currentMonth < 0) { currentMonth = 11; currentYear--; }
                if (currentMonth > 11) { currentMonth = 0; currentYear++; }
                renderCalendar(currentMonth, currentYear);
                // Clear details when switching months
                clearEventDetails();
            }

            // ---- EVENT DETAILS PANEL ----
            function showEventDetails(dateStr) {
                const detailsPanel = document.getElementById('eventDetails');
                const selectedDateDisplay = document.getElementById('selectedDateDisplay');
                const eventList = document.getElementById('eventList');
                const events = calendarEvents[dateStr] || [];
                selectedDateDisplay.textContent = dateStr;
                if (events.length === 0) {
                    eventList.innerHTML = '<div class="text-gray-500 text-sm">No events for this day.</div>';
                } else {
                    eventList.innerHTML = events.map((e, index) => `
                        <div class="flex justify-between items-center bg-white p-2 rounded border border-gray-200">
                            <span>${e}</span>
                            <button onclick="deleteEvent('${dateStr}', '${e}')" class="text-red-500 hover:text-red-700 text-sm">&times;</button>
                        </div>
                    `).join('');
                }
                detailsPanel.classList.remove('hidden');
            }

            function clearEventDetails() {
                document.getElementById('eventDetails').classList.add('hidden');
                document.getElementById('eventList').innerHTML = '';
            }

            // ---- DELETE EVENT ----
            function deleteEvent(dateStr, eventText) {
                if (calendarEvents[dateStr]) {
                    calendarEvents[dateStr] = calendarEvents[dateStr].filter(e => e !== eventText);
                    if (calendarEvents[dateStr].length === 0) {
                        delete calendarEvents[dateStr];
                        // If no events left for this date, clear details panel
                        const detailsPanel = document.getElementById('eventDetails');
                        if (!detailsPanel.classList.contains('hidden')) {
                            const selectedDateDisplay = document.getElementById('selectedDateDisplay');
                            if (selectedDateDisplay.textContent === dateStr) {
                                clearEventDetails();
                            }
                        }
                    } else {
                        // Re-render details for this date
                        showEventDetails(dateStr);
                    }
                    renderCalendar(currentMonth, currentYear);
                }
            }

            // ---- ADD EVENT MODAL ----
            function openAddEventModal(dateStr) {
                document.getElementById('eventDate').value = dateStr;
                document.getElementById('eventDescription').value = '';
                document.getElementById('addEventModal').classList.remove('hidden');
            }

            function closeAddEventModal() {
                document.getElementById('addEventModal').classList.add('hidden');
            }

            function saveEvent() {
                const date = document.getElementById('eventDate').value;
                const desc = document.getElementById('eventDescription').value.trim();
                if (!desc) {
                    alert('Please enter an event description.');
                    return;
                }
                if (!calendarEvents[date]) calendarEvents[date] = [];
                calendarEvents[date].push(desc);
                closeAddEventModal();
                renderCalendar(currentMonth, currentYear);
                // Optionally show details for the updated date
                showEventDetails(date);
            }

            // ---- AUTO-GENERATE SKU ----
            function generateNextSKU() {
                const existingSkus = productsData.map(p => p.sku);
                let maxNum = 0;
                existingSkus.forEach(sku => {
                    const parts = sku.split('-');
                    if (parts.length === 2 && !isNaN(parts[1])) {
                        const num = parseInt(parts[1], 10);
                        if (num > maxNum) maxNum = num;
                    }
                });
                const nextNum = maxNum + 1;
                const padded = String(nextNum).padStart(4, '0');
                return 'PROD-' + padded;
            }

            // ---- OVERRIDE openAddProductModal to auto-fill SKU ----
            if (typeof originalOpenAddProductModal === 'undefined') {
                var originalOpenAddProductModal = openAddProductModal;
            }
            openAddProductModal = function() {
                originalOpenAddProductModal();
                const skuInput = document.getElementById('add-sku');
                if (skuInput) {
                    skuInput.value = generateNextSKU();
                    skuInput.readOnly = true;
                }
            };

            // ---- Safety guard: ensure function exists ----
            if (typeof openAddProductModal !== 'function') {
                window.openAddProductModal = function() {
                    document.getElementById('addProductModal').classList.remove('hidden');
                };
            }

            // ---- Attach event listener ----
            document.getElementById('addProductBtn')?.addEventListener('click', openAddProductModal);

            // ---- INITIALIZE CALENDAR ON PAGE LOAD ----
            document.addEventListener('DOMContentLoaded', function() {
                if (document.getElementById('calendarGrid')) {
                    renderCalendar(currentMonth, currentYear);
                }
            });

            // ---- Also call when page is loaded via AJAX ----
            if (typeof initPage === 'function') {
                const originalInitPage = initPage;
                initPage = function(page) {
                    originalInitPage(page);
                    if (page === 'products') {
                        if (document.getElementById('calendarGrid')) {
                            renderCalendar(currentMonth, currentYear);
                        }
                    }
                };
            }
        </script>

        <!-- ADD EVENT MODAL -->
        <div id="addEventModal" class="fixed inset-0 bg-black/50 hidden z-50 flex items-center justify-center p-4 backdrop-blur-sm">
            <div class="bg-white rounded-xl shadow-2xl w-full max-w-md overflow-hidden border border-gray-100">
                <div class="p-4 bg-gray-900 text-white flex items-center justify-between">
                    <h3 class="font-header font-bold text-sm tracking-wider uppercase">Add Event</h3>
                    <button onclick="closeAddEventModal()" class="text-gray-400 hover:text-white"><i class="fa-solid fa-xmark text-lg"></i></button>
                </div>
                <div class="p-5 space-y-4">
                    <div>
                        <label class="block text-xs font-bold text-gray-700 uppercase">Date</label>
                        <input type="date" id="eventDate" class="w-full mt-1 bg-white border border-gray-300 rounded-lg p-2 text-sm text-gray-900 focus:ring-2 focus:ring-indigo-500" readonly>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-700 uppercase">Event Description</label>
                        <input type="text" id="eventDescription" class="w-full mt-1 bg-white border border-gray-300 rounded-lg p-2 text-sm text-gray-900 focus:ring-2 focus:ring-indigo-500" placeholder="e.g. Restock, Delivery, Meeting">
                    </div>
                </div>
                <div class="bg-gray-50 px-5 py-3.5 border-t border-gray-100 flex justify-end space-x-2">
                    <button onclick="closeAddEventModal()" class="bg-white border border-gray-300 hover:bg-gray-100 text-gray-700 font-medium py-1.5 px-4 rounded-md text-xs transition">Cancel</button>
                    <button onclick="saveEvent()" class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-1.5 px-4 rounded-md text-xs transition shadow-xs">Add Event</button>
                </div>
            </div>
        </div>

        <script>
            // Product stock bar chart
            function initProductStockChart() {
                const canvas = document.getElementById('productStockChart');
                if (!canvas) return;
                // Destroy any existing chart on this canvas
                const existingChart = Chart.getChart('productStockChart');
                if (existingChart) existingChart.destroy();

                const productNames = <?php echo json_encode($product_names); ?>;
                const currentStocks = <?php echo json_encode($product_stocks); ?>;
                const lowThresholds = <?php echo json_encode(array_column($products, 'low_stock_threshold')); ?>;

                const barColors = currentStocks.map((stock, idx) => {
                    return stock > lowThresholds[idx] ? 'rgba(34, 197, 94, 0.8)' : 'rgba(239, 68, 68, 0.8)';
                });
                const borderColors = currentStocks.map((stock, idx) => {
                    return stock > lowThresholds[idx] ? 'rgb(34, 197, 94)' : 'rgb(239, 68, 68)';
                });

                new Chart(canvas.getContext('2d'), {
                    type: 'bar',
                    data: {
                        labels: productNames,
                        datasets: [{
                            label: 'Stock Quantity',
                            data: currentStocks,
                            backgroundColor: barColors,
                            borderColor: borderColors,
                            borderWidth: 1,
                            borderRadius: 4,
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                callbacks: {
                                    label: function(context) {
                                        return `Stock: ${context.raw} pcs`;
                                    },
                                    title: function(context) {
                                        return context[0].label;
                                    }
                                }
                            }
                        },
                        scales: {
                            x: {
                                grid: { display: false },
                                ticks: {
                                    maxRotation: 45,
                                    minRotation: 30,
                                    font: { size: window.innerWidth < 640 ? 8 : 10 }
                                }
                            },
                            y: {
                                beginAtZero: true,
                                grid: { color: 'rgba(0,0,0,0.05)' }
                            }
                        }
                    }
                });
            }
            document.addEventListener('DOMContentLoaded', initProductStockChart);
        </script>

    <?php elseif ($page === 'users'): ?>
        <?php
            $total_users = count($users);
            $role_counts = array_reduce($users, function($carry, $user) {
                $role = $user['role'];
                $carry[$role] = ($carry[$role] ?? 0) + 1;
                return $carry;
            }, []);
            $total_admins = $role_counts['Admin'] ?? 0;
            $total_managers = $role_counts['Manager'] ?? 0;
            $total_employees = $role_counts['Employee'] ?? 0;
        ?>
        <!-- Users Management with role pills -->
        <main class="p-4 sm:p-6 space-y-6">
            <div>
                <h1 class="font-header text-2xl font-bold text-gray-800">Users Management</h1>
                <p class="text-sm text-gray-500">Manage access levels for Admin, Employee, and Manager roles.</p>
            </div>

            <!-- Stats Cards Grid -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <div class="bg-white p-5 rounded-xl border border-gray-200 shadow-md flex items-center space-x-4">
                    <div class="p-3 bg-emerald-100 text-emerald-600 rounded-lg w-12 h-12 flex items-center justify-center"><i class="fa-solid fa-users text-2xl"></i></div>
                    <div>
                        <p class="text-sm text-gray-500 font-medium">Total Users</p>
                        <p class="text-2xl font-bold text-gray-800" id="total-users-count"><?php echo $total_users; ?></p>
                    </div>
                </div>
                <div class="bg-white p-5 rounded-xl border border-gray-200 shadow-md flex items-center space-x-4">
                    <div class="p-3 bg-purple-100 text-purple-600 rounded-lg w-12 h-12 flex items-center justify-center"><i class="fa-solid fa-user-shield text-2xl"></i></div>
                    <div>
                        <p class="text-sm text-gray-500 font-medium">Admins</p>
                        <p class="text-2xl font-bold text-gray-800" id="total-admins-count"><?php echo $total_admins; ?></p>
                    </div>
                </div>
                <div class="bg-white p-5 rounded-xl border border-gray-200 shadow-md flex items-center space-x-4">
                    <div class="p-3 bg-blue-100 text-blue-600 rounded-lg w-12 h-12 flex items-center justify-center"><i class="fa-solid fa-user-tie text-2xl"></i></div>
                    <div>
                        <p class="text-sm text-gray-500 font-medium">Managers</p>
                        <p class="text-2xl font-bold text-gray-800" id="total-managers-count"><?php echo $total_managers; ?></p>
                    </div>
                </div>
                <div class="bg-white p-5 rounded-xl border border-gray-200 shadow-md flex items-center space-x-4">
                    <div class="p-3 bg-gray-100 text-gray-600 rounded-lg w-12 h-12 flex items-center justify-center"><i class="fa-solid fa-user text-2xl"></i></div>
                    <div>
                        <p class="text-sm text-gray-500 font-medium">Employees</p>
                        <p class="text-2xl font-bold text-gray-800" id="total-employees-count"><?php echo $total_employees; ?></p>
                    </div>
                </div>
            </div>

            <!-- Search & Add User -->
            <div class="mb-4">
                <div class="flex flex-col sm:flex-row gap-3 items-center">
                    <div class="relative w-full sm:flex-1">
                        <i class="fa-solid fa-magnifying-glass absolute left-3.5 top-1/2 -translate-y-1/2 text-gray-400 text-sm"></i>
                        <input type="text" id="userSearch" onkeyup="filterTable('userSearch', 'userTable')" placeholder="Search users..." class="w-full pl-10 pr-4 py-2.5 bg-white border border-gray-200 rounded-xl text-sm focus:outline-hidden focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 transition-all">
                    </div>
                    <button id="addUserBtn" class="bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-bold py-2.5 px-5 rounded-xl tracking-wide transition shadow-md hover:shadow-lg w-full sm:w-auto flex items-center justify-center space-x-2 shrink-0">
                        <i class="fa-solid fa-plus"></i>
                        <span>Add User</span>
                    </button>
                </div>
                <!-- PILL FILTERS for Roles -->
                <div id="userFilters" class="mt-3 flex flex-wrap gap-2">
                    <?php
                    $roles = array_unique(array_column($users, 'role'));
                    foreach ($roles as $role):
                    ?>
                        <button class="filter-pill user-pill px-4 py-2 text-xs font-semibold rounded-full border-2 border-gray-300 bg-white text-gray-700 hover:bg-gray-100 transition flex items-center gap-2" data-filter="role" data-value="<?php echo htmlspecialchars($role); ?>" onclick="togglePill(this, 'userTable')">
                            <i class="fa-regular fa-circle text-gray-400 text-xs"></i>
                            <span><?php echo htmlspecialchars($role); ?></span>
                        </button>
                    <?php endforeach; ?>
                    <button class="filter-pill user-pill px-4 py-2 text-xs font-semibold rounded-full border-2 border-emerald-600 bg-emerald-600 text-white shadow-md flex items-center gap-2 active" data-filter="all" data-value="all" onclick="togglePill(this, 'userTable')">
                        <i class="fa-regular fa-circle-dot text-white text-xs"></i>
                        <span>All</span>
                    </button>
                </div>
            </div>

            <!-- Table -->
            <div class="bg-white rounded-xl border border-gray-200 shadow-lg">
                <div class="px-6 py-4 border-b border-gray-200 flex items-center space-x-2">
                    <i class="fa-solid fa-users text-indigo-500"></i>
                    <h3 class="font-header text-lg font-bold text-gray-800">User List</h3>
                </div>
                <div class="overflow-x-auto no-scrollbar">
                    <table id="userTable" class="w-full text-left border-collapse min-w-[800px]">
                        <thead class="sticky top-0 z-10 bg-gray-50">
                            <tr class="bg-gray-50 text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                <th class="px-6 py-3 border-b border-gray-200">Name</th>
                                <th class="px-6 py-3 border-b border-gray-200">Role</th>
                                <th class="px-6 py-3 border-b border-gray-200">Status</th>
                                <th class="px-6 py-3 border-b border-gray-200">Created At</th>
                                <th class="px-6 py-3 border-b border-gray-200">Updated At</th>
                                <th class="px-6 py-3 border-b border-gray-200 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 text-sm text-gray-700" id="userTableBody">
                            <?php foreach ($users as $user): ?>
                                <tr id="user-<?php echo $user['id']; ?>" data-role="<?php echo htmlspecialchars($user['role']); ?>">
                                    <td class="px-6 py-4 font-header font-medium text-gray-900 user-name"><?php echo htmlspecialchars($user['name']); ?></td>
                                    <td class="px-6 py-4 user-role">
                                        <?php
                                            $roleClass = '';
                                            if ($user['role'] === 'Admin') $roleClass = 'bg-purple-100 text-purple-800';
                                            elseif ($user['role'] === 'Manager') $roleClass = 'bg-blue-100 text-blue-800';
                                            else $roleClass = 'bg-gray-100 text-gray-800';
                                        ?>
                                        <span class="px-2 py-1 text-xs font-bold rounded-md <?php echo $roleClass; ?>"><?php echo $user['role']; ?></span>
                                    </td>
                                    <td class="px-6 py-4 text-green-600 font-medium user-status"><?php echo $user['status']; ?></td>
                                    <td class="px-6 py-4 text-gray-500 text-xs font-mono user-created-at"><?php echo $user['created_at']; ?></td>
                                    <td class="px-6 py-4 text-gray-500 text-xs font-mono user-updated-at"><?php echo $user['updated_at']; ?></td>
                                    <td class="px-6 py-4 text-sm text-right space-x-2 whitespace-nowrap">
                                        <button onclick="openEditUserModal('<?php echo $user['id']; ?>')" class="text-indigo-600 hover:text-indigo-900 bg-indigo-50 hover:bg-indigo-100 font-medium rounded-md px-2.5 py-1.5 transition text-xs">Edit</button>
                                        <button onclick="deleteUser('<?php echo $user['id']; ?>')" class="text-rose-600 hover:text-rose-900 bg-rose-50 hover:bg-rose-100 font-medium rounded-md px-2.5 py-1.5 transition text-xs">Delete</button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Employee chart -->
            <div class="bg-white p-4 sm:p-6 rounded-xl border border-gray-200 shadow-md mt-6">
                <div class="flex items-center justify-between mb-4">
                    <div class="flex items-center space-x-2">
                        <i class="fa-solid fa-chart-simple text-indigo-500"></i>
                        <h3 class="font-header text-lg font-bold text-gray-800">Today’s Employee Performance</h3>
                    </div>
                    <button onclick="openCalendarModal('employeeChart')" class="text-indigo-500 hover:text-indigo-700 transition text-sm flex items-center gap-1.5 bg-indigo-50 hover:bg-indigo-100 px-3 py-1.5 rounded-full border border-indigo-200">
                        <i class="fa-regular fa-calendar-days"></i>
                        <span class="text-xs font-medium hidden sm:inline">Filter by date</span>
                    </button>
                </div>
                <div class="relative w-full h-72">
                    <canvas id="employeeChart"></canvas>
                </div>
            </div>
        </main>

        <script>
            // Attach event listener to Add User button
            document.getElementById('addUserBtn')?.addEventListener('click', openAddUserModal);

            function initEmployeeChart() {
                const canvas = document.getElementById('employeeChart');
                if (!canvas) return;
                // Destroy any existing chart on this canvas
                const existingChart = Chart.getChart('employeeChart');
                if (existingChart) existingChart.destroy();

                const employeeData = [
                    { name: 'Juan Dela Cruz', products: 8, profit: 450.00 },
                    { name: 'Maria Santos', products: 12, profit: 680.00 },
                    { name: 'Ian Reyes', products: 5, profit: 220.00 },
                    { name: 'Anna Lopez', products: 9, profit: 510.00 }
                ];
                new Chart(canvas.getContext('2d'), {
                    type: 'bar',
                    data: {
                        labels: employeeData.map(e => e.name),
                        datasets: [
                            { label: 'Products Sold', data: employeeData.map(e => e.products), backgroundColor: 'rgba(79, 70, 229, 0.75)', borderRadius: 4, order: 1 },
                            { label: 'Profit (₱)', data: employeeData.map(e => e.profit), backgroundColor: 'rgba(13, 148, 136, 0.75)', borderRadius: 4, order: 2 }
                        ]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                labels: { font: { size: 12 }, boxWidth: 12, padding: 16 }
                            }
                        },
                        scales: {
                            y: { beginAtZero: true, grid: { color: 'rgba(0,0,0,0.05)' } },
                            x: { grid: { display: false } }
                        }
                    }
                });
            }
            document.addEventListener('DOMContentLoaded', initEmployeeChart);
        </script>

    <?php elseif ($page === 'transactions'): ?>
        <!-- Transactions with pagination and status pills -->
        <main class="p-4 sm:p-6 space-y-6">
            <div>
                <h1 class="font-header text-2xl font-bold text-gray-800">Transactions Ledger</h1>
                <p class="text-sm text-gray-500">Tracks structural sales revenue and balance collections.</p>
            </div>
            <div class="mb-4">
                <div class="flex flex-col sm:flex-row gap-3 items-center">
                    <div class="relative w-full">
                        <i class="fa-solid fa-magnifying-glass absolute left-3.5 top-1/2 -translate-y-1/2 text-gray-400 text-sm"></i>
                        <input type="text" id="txnSearch" onkeyup="filterTable('txnSearch', 'txnTable', 'txnPagination')" placeholder="Search transactions..." class="w-full pl-10 pr-4 py-2.5 bg-white border border-gray-200 rounded-xl text-sm focus:outline-hidden focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 transition-all">
                    </div>
                </div>
                <!-- PILL FILTERS for Status -->
                <div id="txnFilters" class="mt-3 flex flex-wrap gap-2">
                    <button class="filter-pill txn-pill px-4 py-2 text-xs font-semibold rounded-full border-2 border-orange-600 bg-orange-600 text-white shadow-md flex items-center gap-2 active" data-filter="all" data-value="all" onclick="togglePill(this, 'txnTable', 'txnPagination')">
                        <i class="fa-regular fa-circle-dot text-white text-xs"></i>
                        <span>All</span>
                    </button>
                    <button class="filter-pill txn-pill px-4 py-2 text-xs font-semibold rounded-full border-2 border-gray-300 bg-white text-gray-700 hover:bg-gray-100 transition flex items-center gap-2" data-filter="status" data-value="owed" onclick="togglePill(this, 'txnTable', 'txnPagination')">
                        <i class="fa-regular fa-circle text-gray-400 text-xs"></i>
                        <span>Owed</span>
                    </button>
                    <button class="filter-pill txn-pill px-4 py-2 text-xs font-semibold rounded-full border-2 border-gray-300 bg-white text-gray-700 hover:bg-gray-100 transition flex items-center gap-2" data-filter="status" data-value="settled" onclick="togglePill(this, 'txnTable', 'txnPagination')">
                        <i class="fa-regular fa-circle text-gray-400 text-xs"></i>
                        <span>Settled</span>
                    </button>
                </div>
            </div>
            <!-- Table -->
            <div class="bg-white rounded-xl border border-gray-200 shadow-lg">
                <div class="px-6 py-4 border-b border-gray-200 flex items-center space-x-2">
                    <i class="fa-solid fa-receipt text-indigo-500"></i>
                    <h3 class="font-header text-lg font-bold text-gray-800">Transaction List</h3>
                </div>
                <div class="overflow-x-auto no-scrollbar">
                    <table id="txnTable" class="w-full text-left border-collapse min-w-[750px]">
                        <thead class="sticky top-0 z-10 bg-gray-50">
                            <tr class="bg-gray-50 text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                <th class="px-4 py-3 border-b border-gray-200">Item</th>
                                <th class="px-4 py-3 border-b border-gray-200">Date</th>
                                <th class="px-4 py-3 border-b border-gray-200">Qty</th>
                                <th class="px-4 py-3 border-b border-gray-200">Total Bill</th>
                                <th class="px-4 py-3 border-b border-gray-200">Amount Paid</th>
                                <th class="px-4 py-3 border-b border-gray-200">Status</th>
                                <th class="px-4 py-3 border-b border-gray-200">Net Profit</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 text-sm text-gray-700">
                            <?php foreach ($transactions as $txn):
                                $total_bill = $txn['qty'] * $txn['selling_price'];
                                $total_capital = $txn['qty'] * $txn['cost_price'];
                                $total_profit = $total_bill - $total_capital;
                                $balance_owed = $total_bill - $txn['amount_paid'];
                                $status = ($balance_owed > 0) ? 'owed' : 'settled';
                            ?>
                                <tr id="txn-row-<?php echo $txn['id']; ?>" data-status="<?php echo $status; ?>">
                                    <td class="px-4 py-4 font-medium text-gray-900"><?php echo htmlspecialchars($txn['item']); ?></td>
                                    <td class="px-4 py-4 text-gray-500 text-xs font-mono"><?php echo $txn['created_at']; ?></td>
                                    <td class="px-4 py-4 text-gray-600 font-mono"><?php echo $txn['qty']; ?></td>
                                    <td class="px-4 py-4 font-semibold">₱<?php echo number_format($total_bill, 2); ?></td>
                                    <td class="px-4 py-4 text-gray-700">₱<?php echo number_format($txn['amount_paid'], 2); ?></td>
                                    <td class="px-4 py-4" id="txn-status-<?php echo $txn['id']; ?>">
                                        <?php if ($balance_owed > 0): ?>
                                            <div class="flex flex-col items-start gap-1">
                                                <span class="inline-flex items-center px-2 py-1 text-xs font-semibold rounded-md bg-rose-50 text-rose-700 border border-rose-200">Owed: ₱<?php echo number_format($balance_owed, 2); ?></span>
                                                <button onclick="markAsPaid('<?php echo $txn['id']; ?>')" class="bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold py-1 px-2 rounded-md transition shadow-sm">Mark Paid</button>
                                            </div>
                                        <?php else: ?>
                                            <span class="inline-flex items-center px-2 py-1 text-xs font-semibold rounded-md bg-teal-50 text-teal-700 border border-teal-200">Fully Settled</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-4 py-4 text-teal-600 font-bold font-mono">₱<?php echo number_format($total_profit, 2); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <!-- Pagination controls -->
            <div id="txnPagination" class="mt-4 flex justify-center"></div>
        </main>
        <script>
            function markAsPaid(txnId) {
                var txn = transactions.find(t => t.id === txnId);
                if (!txn) return;
                txn.amount_paid = txn.qty * txn.selling_price;
                var row = document.getElementById('txn-row-' + txnId);
                if (row) {
                    // Update status cell
                    var statusCell = document.getElementById('txn-status-' + txnId);
                    if (statusCell) {
                        statusCell.innerHTML = `<span class="inline-flex items-center px-2 py-1 text-xs font-semibold rounded-md bg-teal-50 text-teal-700 border border-teal-200">Fully Settled</span>`;
                    }
                    // Update data-status attribute to "settled"
                    row.setAttribute('data-status', 'settled');
                    // If "owed" filter is active, re-apply filters to hide this row
                    var activeOwedPill = document.querySelector('#txnFilters .filter-pill[data-filter="status"][data-value="owed"].active');
                    if (activeOwedPill) {
                        applyFilters('txnTable', 'txnPagination');
                    }
                }
            }
        </script>

    <?php endif; ?>
</div>
<?php
// Capture dynamic content
$dynamic_content = ob_get_clean();

// If AJAX, output only the dynamic content and exit
if ($is_ajax) {
    echo $dynamic_content;
    exit;
}

// Otherwise, output full layout
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inventory Management System</title>
    <!-- Favicon -->
    <link rel="icon" type="image/png" href="icon.png">
    <!-- Tailwind CSS Play CDN (latest) -->
    <script src="https://cdn.tailwindcss.com">
    </script>
    <!-- FontAwesome Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Chart.js from Cloudflare CDN (v4.4.0) -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.0/chart.umd.min.js">
    </script>
    <!-- HTML5-QRCode library for camera scanning -->
    <script src="https://unpkg.com/html5-qrcode">
    </script>
    <!-- Google Fonts: Poppins for headers, Inter for body -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Poppins:wght@400;600;700;800&display=swap" rel="stylesheet">
    <style>
        .no-scrollbar::-webkit-scrollbar { display: none; }
        .no-scrollbar { -ms-overflow-style: none; scrollbar-width: none; }
        #reader {
            min-height: 300px;
            width: 100%;
            background: #000;
        }
        @keyframes subtle-bounce { 0%,100% { transform: translateX(0); } 50% { transform: translateX(4px); } }
        .swipe-hint { animation: subtle-bounce 2s infinite ease-in-out; }
        .modal-scroll { max-height: calc(100vh - 180px); }
        .font-header { font-family: 'Poppins', sans-serif; }
        .font-body { font-family: 'Inter', sans-serif; }
        .pagination-btn.active {
            background-color: #4f46e5;
            color: white;
            border-color: #4f46e5;
        }
        #dynamic-content {
            /* removed transition for instant switching */
        }
        #dynamic-content.fade-out { opacity: 0; }

        /* Pill hover enhancements */
        .product-pill { transition: background-color 0.2s, border-color 0.2s; }
        .product-pill:hover { background-color: #dbeafe; }
        .product-pill.active:hover { background-color: #1e40af; }

        .user-pill { transition: background-color 0.2s, border-color 0.2s; }
        .user-pill:hover { background-color: #d1fae5; }
        .user-pill.active:hover { background-color: #065f46; }

        .txn-pill { transition: background-color 0.2s, border-color 0.2s; }
        .txn-pill:hover { background-color: #ffedd5; }
        .txn-pill.active:hover { background-color: #9a3412; }

        /* Splash screen animations - smooth zoom in/out */
        @keyframes zoom-in-out {
            0% { transform: scale(0.8) rotate(0deg); }
            50% { transform: scale(1.2) rotate(5deg); }
            100% { transform: scale(0.8) rotate(0deg); }
        }
        .animate-zoom-in-out {
            animation: zoom-in-out 3s ease-in-out infinite;
        }
        #splash-screen {
            transition: opacity 1s ease;
        }

        /* Remove gradients, set body background to white */
        body {
            background: #ffffff !important;
            min-height: 100vh;
            font-family: 'Inter', sans-serif;
        }
        /* Remove page-specific background classes */
        body.page-pos,
        body.page-dashboard,
        body.page-products,
        body.page-users,
        body.page-transactions {
            background: #ffffff !important;
        }

        /* Glow effect for days with events */
        .has-event {
            box-shadow: 0 0 12px 2px rgba(79, 70, 229, 0.5);
            border-color: #4f46e5 !important;
        }
    </style>
</head>
<body class="font-body antialiased">

    <!-- SPLASH SCREEN -->
    <div id="splash-screen" class="fixed inset-0 z-[9999] flex flex-col items-center justify-center bg-gradient-to-br from-indigo-600 to-purple-700 transition-opacity duration-700">
        <img src="icon.png" alt="Logo" class="h-24 w-24 md:h-32 md:w-32 object-contain animate-zoom-in-out">
        <div class="mt-6 text-white font-header font-bold text-xl tracking-wider animate-pulse">
            CLOUDSPACEPH INVENTORY
        </div>
        <div class="mt-4 w-12 h-1 bg-white/50 rounded-full animate-pulse"></div>
    </div>

    <div class="flex h-screen overflow-hidden">

        <!-- SIDEBAR (desktop) -->
        <div class="w-64 bg-gray-900 text-white flex flex-col justify-between hidden md:flex shrink-0">
            <div>
                <div class="h-16 flex items-center justify-center bg-gray-950 font-header font-bold text-lg tracking-wider border-b border-gray-800">
                    <img src="icon.png" alt="Logo" class="h-8 w-8 mr-2">
                    CLOUDSPACEPH INVENTORY
                </div>
                <nav class="mt-6 px-4 space-y-2" id="sidebar-nav">
                    <a href="?page=pos" class="flex items-center px-4 py-2.5 text-sm font-medium rounded-lg transition <?php echo $page === 'pos' ? 'bg-indigo-600 text-white' : 'text-gray-400 hover:bg-gray-800 hover:text-white'; ?>" data-page="pos">
                        <i class="fa-solid fa-cash-register w-6"></i> POS (Payment)
                    </a>
                    <a href="?page=dashboard" class="flex items-center px-4 py-2.5 text-sm font-medium rounded-lg transition <?php echo $page === 'dashboard' ? 'bg-indigo-600 text-white' : 'text-gray-400 hover:bg-gray-800 hover:text-white'; ?>" data-page="dashboard">
                        <i class="fa-solid fa-chart-pie w-6"></i> Dashboard
                    </a>
                    <a href="?page=products" class="flex items-center px-4 py-2.5 text-sm font-medium rounded-lg transition <?php echo $page === 'products' ? 'bg-indigo-600 text-white' : 'text-gray-400 hover:bg-gray-800 hover:text-white'; ?>" data-page="products">
                        <i class="fa-solid fa-box w-6"></i> Products
                    </a>
                    <a href="?page=users" class="flex items-center px-4 py-2.5 text-sm font-medium rounded-lg transition <?php echo $page === 'users' ? 'bg-indigo-600 text-white' : 'text-gray-400 hover:bg-gray-800 hover:text-white'; ?>" data-page="users">
                        <i class="fa-solid fa-users-gear w-6"></i> Users Management
                    </a>
                    <a href="?page=transactions" class="flex items-center px-4 py-2.5 text-sm font-medium rounded-lg transition <?php echo $page === 'transactions' ? 'bg-indigo-600 text-white' : 'text-gray-400 hover:bg-gray-800 hover:text-white'; ?>" data-page="transactions">
                        <i class="fa-solid fa-receipt w-6 text-indigo-400"></i> Transactions
                    </a>
                </nav>
            </div>
            <div class="p-4 border-t border-gray-800">
                <a href="#" class="flex items-center justify-center w-full bg-red-600/20 hover:bg-red-600 text-red-400 hover:text-white text-sm font-medium py-2 px-4 rounded-lg transition border border-red-600/30">
                    <i class="fa-solid fa-right-from-bracket mr-2"></i> Logout
                </a>
            </div>
        </div>

        <!-- MOBILE TAB BAR -->
        <div class="md:hidden fixed bottom-3 left-4 right-4 bg-gray-900/95 backdrop-blur-md border border-gray-800/80 z-50 shadow-xl rounded-2xl overflow-hidden">
            <nav class="flex justify-around items-center h-16 px-1" id="mobile-nav">
                <a href="?page=pos" class="flex flex-col items-center justify-center flex-1 py-1 rounded-xl transition-all duration-200 <?php echo $page === 'pos' ? 'text-white bg-indigo-600 font-bold scale-105 shadow-md shadow-indigo-600/30 mx-1' : 'text-gray-400 hover:text-gray-200'; ?>" data-page="pos">
                    <i class="fa-solid fa-cash-register text-base"></i>
                    <span class="text-[10px] mt-0.5 tracking-wide">POS</span>
                </a>
                <a href="?page=dashboard" class="flex flex-col items-center justify-center flex-1 py-1 rounded-xl transition-all duration-200 <?php echo $page === 'dashboard' ? 'text-white bg-indigo-600 font-bold scale-105 shadow-md shadow-indigo-600/30 mx-1' : 'text-gray-400 hover:text-gray-200'; ?>" data-page="dashboard">
                    <i class="fa-solid fa-chart-pie text-base"></i>
                    <span class="text-[10px] mt-0.5 tracking-wide">Dash</span>
                </a>
                <a href="?page=products" class="flex flex-col items-center justify-center flex-1 py-1 rounded-xl transition-all duration-200 <?php echo $page === 'products' ? 'text-white bg-indigo-600 font-bold scale-105 shadow-md shadow-indigo-600/30 mx-1' : 'text-gray-400 hover:text-gray-200'; ?>" data-page="products">
                    <i class="fa-solid fa-box text-base"></i>
                    <span class="text-[10px] mt-0.5 tracking-wide">Products</span>
                </a>
                <a href="?page=users" class="flex flex-col items-center justify-center flex-1 py-1 rounded-xl transition-all duration-200 <?php echo $page === 'users' ? 'text-white bg-indigo-600 font-bold scale-105 shadow-md shadow-indigo-600/30 mx-1' : 'text-gray-400 hover:text-gray-200'; ?>" data-page="users">
                    <i class="fa-solid fa-users-gear text-base"></i>
                    <span class="text-[10px] mt-0.5 tracking-wide">Users</span>
                </a>
                <a href="?page=transactions" class="flex flex-col items-center justify-center flex-1 py-1 rounded-xl transition-all duration-200 <?php echo $page === 'transactions' ? 'text-white bg-indigo-600 font-bold scale-105 shadow-md shadow-indigo-600/30 mx-1' : 'text-gray-400 hover:text-gray-200'; ?>" data-page="transactions">
                    <i class="fa-solid fa-receipt text-base"></i>
                    <span class="text-[10px] mt-0.5 tracking-wide">Txns</span>
                </a>
            </nav>
        </div>

        <!-- MAIN VIEW WRAPPER -->
        <div class="flex-1 flex flex-col overflow-hidden">

            <!-- TOP NAVBAR -->
            <header class="h-16 bg-white border-b border-gray-200 flex items-center justify-between px-4 sm:px-6 shrink-0 border-l-4 border-<?php echo $current_page_info['color']; ?>-500" id="main-header">
                <div class="flex items-center space-x-2 md:hidden">
                    <img src="icon.png" alt="Logo" class="h-6 w-6">
                    <span class="font-header font-bold text-sm tracking-wider text-gray-800">CLOUDSPACEPH INVENTORY</span>
                </div>
                <div class="flex items-center space-x-4 ml-auto">
                    <span id="browser-date" class="text-xs bg-gray-100 text-gray-600 font-medium px-2.5 py-1.5 rounded-lg border border-gray-200 hidden sm:inline-block">
                        <i class="fa-regular fa-calendar-days mr-1.5 text-indigo-500"></i> Loading...
                    </span>
                    <span class="text-xs sm:text-sm font-medium text-gray-700"><i class="fa-solid fa-user-shield text-gray-400 mr-1"></i> Admin</span>
                    <a href="#" class="md:hidden text-gray-600 hover:text-indigo-600 transition ml-2">
                        <i class="fa-solid fa-right-from-bracket text-base"></i>
                    </a>
                </div>
            </header>

            <!-- DYNAMIC CONTENT (injected) -->
            <?php echo $dynamic_content; ?>

            <!-- CALENDAR DATE PICKER MODAL -->
            <div id="calendarModal" class="fixed inset-0 bg-black/50 hidden z-50 flex items-center justify-center p-4 backdrop-blur-sm">
                <div class="bg-white rounded-xl shadow-2xl w-full max-w-md overflow-hidden border border-gray-200 transform transition-all">
                    <div class="p-4 bg-gray-900 text-white flex items-center justify-between rounded-t-xl">
                        <h3 class="font-header font-bold text-sm tracking-wider">
                            <i class="fa-regular fa-calendar-days mr-2"></i> Select Date
                        </h3>
                        <button onclick="closeCalendarModal()" class="text-gray-400 hover:text-white transition">
                            <i class="fa-solid fa-xmark text-lg"></i>
                        </button>
                    </div>
                    <div class="p-6 space-y-4">
                        <div>
                            <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1">Choose a date</label>
                            <input type="date" id="calendarDateInput" class="w-full bg-white border border-gray-300 rounded-lg px-4 py-2.5 text-sm text-gray-900 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none transition">
                        </div>
                        <div class="text-xs text-gray-500" id="calendarHelperText">Select a date to view data for that day.</div>
                    </div>
                    <div class="bg-gray-50 px-5 py-3.5 border-t border-gray-100 flex justify-end space-x-2">
                        <button onclick="closeCalendarModal()" class="bg-white border border-gray-300 hover:bg-gray-100 text-gray-700 font-medium py-1.5 px-4 rounded-md text-xs transition">Cancel</button>
                        <button onclick="applyCalendarDate()" class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-1.5 px-4 rounded-md text-xs transition shadow-sm">Apply Date</button>
                    </div>
                </div>
            </div>

            <!-- ADD PRODUCT MODAL -->
            <div id="addProductModal" class="fixed inset-0 bg-black/50 hidden z-50 flex items-center justify-center p-4 backdrop-blur-sm">
                <div class="bg-white rounded-xl shadow-2xl w-full max-w-md overflow-hidden border border-gray-100">
                    <div class="p-4 bg-gray-900 text-white flex items-center justify-between">
                        <h3 class="font-header font-bold text-sm tracking-wider uppercase">Add New Product</h3>
                        <button onclick="closeAddProductModal()" class="text-gray-400 hover:text-white"><i class="fa-solid fa-xmark text-lg"></i></button>
                    </div>
                    <div class="p-5 space-y-4">
                        <div>
                            <label class="block text-xs font-bold text-gray-700 uppercase">SKU</label>
                            <input type="text" id="add-sku" class="w-full mt-1 bg-white border border-gray-300 rounded-lg p-2 text-sm text-gray-900 focus:ring-2 focus:ring-indigo-500" placeholder="e.g. PROD-9999" readonly>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-700 uppercase">Product Name</label>
                            <input type="text" id="add-name" class="w-full mt-1 bg-white border border-gray-300 rounded-lg p-2 text-sm text-gray-900 focus:ring-2 focus:ring-indigo-500" placeholder="Product name">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-700 uppercase">Category</label>
                            <input type="text" id="add-category" class="w-full mt-1 bg-white border border-gray-300 rounded-lg p-2 text-sm text-gray-900 focus:ring-2 focus:ring-indigo-500" placeholder="e.g. Electronics">
                        </div>
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-bold text-gray-700 uppercase">Cost (₱)</label>
                                <input type="number" step="0.01" id="add-cost" class="w-full mt-1 bg-white border border-gray-300 rounded-lg p-2 text-sm text-gray-900 focus:ring-2 focus:ring-indigo-500">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-gray-700 uppercase">Price (₱)</label>
                                <input type="number" step="0.01" id="add-price" class="w-full mt-1 bg-white border border-gray-300 rounded-lg p-2 text-sm text-gray-900 focus:ring-2 focus:ring-indigo-500">
                            </div>
                        </div>
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-bold text-gray-700 uppercase">Stock</label>
                                <input type="number" id="add-stock" class="w-full mt-1 bg-white border border-gray-300 rounded-lg p-2 text-sm text-gray-900 focus:ring-2 focus:ring-indigo-500">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-gray-700 uppercase">Low Stock Threshold</label>
                                <input type="number" id="add-threshold" class="w-full mt-1 bg-white border border-gray-300 rounded-lg p-2 text-sm text-gray-900 focus:ring-2 focus:ring-indigo-500">
                            </div>
                        </div>
                    </div>
                    <div class="bg-gray-50 px-5 py-3.5 border-t border-gray-100 flex justify-end space-x-2">
                        <button onclick="closeAddProductModal()" class="bg-white border border-gray-300 hover:bg-gray-100 text-gray-700 font-medium py-1.5 px-4 rounded-md text-xs transition">Cancel</button>
                        <button onclick="saveNewProduct()" class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-1.5 px-4 rounded-md text-xs transition shadow-xs">Add Product</button>
                    </div>
                </div>
            </div>

            <!-- EDIT PRODUCT MODAL (Global) -->
            <div id="editProductModal" class="fixed inset-0 bg-black/50 hidden z-50 flex items-center justify-center p-4 backdrop-blur-sm">
                <div class="bg-white rounded-xl shadow-2xl w-full max-w-md overflow-hidden border border-gray-100">
                    <div class="p-4 bg-gray-900 text-white flex items-center justify-between">
                        <h3 class="font-header font-bold text-sm tracking-wider uppercase">Edit Product</h3>
                        <button onclick="closeEditProductModal()" class="text-gray-400 hover:text-white"><i class="fa-solid fa-xmark text-lg"></i></button>
                    </div>
                    <div class="p-5 space-y-4">
                        <div>
                            <label class="block text-xs font-bold text-gray-500 uppercase">Product SKU</label>
                            <input type="text" id="edit-sku" readonly class="w-full mt-1 bg-gray-100 text-gray-500 border border-gray-200 rounded-lg p-2 text-sm font-mono">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-700 uppercase">Product Name</label>
                            <input type="text" id="edit-name" class="w-full mt-1 bg-white border border-gray-300 rounded-lg p-2 text-sm text-gray-900 focus:ring-2 focus:ring-indigo-500">
                        </div>
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-bold text-gray-700 uppercase">Cost (₱)</label>
                                <input type="number" step="0.01" id="edit-cost" class="w-full mt-1 bg-white border border-gray-300 rounded-lg p-2 text-sm font-bold text-gray-900 focus:ring-2 focus:ring-indigo-500">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-gray-700 uppercase">Price (₱)</label>
                                <input type="number" step="0.01" id="edit-price" class="w-full mt-1 bg-white border border-gray-300 rounded-lg p-2 text-sm font-bold text-gray-900 focus:ring-2 focus:ring-indigo-500">
                            </div>
                        </div>
                    </div>
                    <div class="bg-gray-50 px-5 py-3.5 border-t border-gray-100 flex justify-end space-x-2">
                        <button onclick="closeEditProductModal()" class="bg-white border border-gray-300 hover:bg-gray-100 text-gray-700 font-medium py-1.5 px-4 rounded-md text-xs transition">Cancel</button>
                        <button onclick="saveProductEdits()" class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-1.5 px-4 rounded-md text-xs transition shadow-xs">Save Updates</button>
                    </div>
                </div>
            </div>

            <!-- ADD USER MODAL -->
            <div id="addUserModal" class="fixed inset-0 bg-black/50 hidden z-50 flex items-center justify-center p-4 backdrop-blur-sm">
                <div class="bg-white rounded-xl shadow-2xl w-full max-w-md overflow-hidden border border-gray-100">
                    <div class="p-4 bg-gray-900 text-white flex items-center justify-between">
                        <h3 class="font-header font-bold text-sm tracking-wider uppercase">Add New User</h3>
                        <button onclick="closeAddUserModal()" class="text-gray-400 hover:text-white"><i class="fa-solid fa-xmark text-lg"></i></button>
                    </div>
                    <div class="p-5 space-y-4">
                        <div>
                            <label class="block text-xs font-bold text-gray-700 uppercase">Name</label>
                            <input type="text" id="add-user-name" class="w-full mt-1 bg-white border border-gray-300 rounded-lg p-2 text-sm text-gray-900 focus:ring-2 focus:ring-indigo-500" placeholder="Full name">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-700 uppercase">Role</label>
                            <select id="add-user-role" class="w-full mt-1 bg-white border border-gray-300 rounded-lg p-2 text-sm text-gray-900 focus:ring-2 focus:ring-indigo-500">
                                <option value="Admin">Admin</option>
                                <option value="Manager">Manager</option>
                                <option value="Employee" selected>Employee</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-700 uppercase">Status</label>
                            <select id="add-user-status" class="w-full mt-1 bg-white border border-gray-300 rounded-lg p-2 text-sm text-gray-900 focus:ring-2 focus:ring-indigo-500">
                                <option value="Active" selected>Active</option>
                                <option value="Inactive">Inactive</option>
                            </select>
                        </div>
                    </div>
                    <div class="bg-gray-50 px-5 py-3.5 border-t border-gray-100 flex justify-end space-x-2">
                        <button onclick="closeAddUserModal()" class="bg-white border border-gray-300 hover:bg-gray-100 text-gray-700 font-medium py-1.5 px-4 rounded-md text-xs transition">Cancel</button>
                        <button onclick="saveNewUser()" class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-1.5 px-4 rounded-md text-xs transition shadow-xs">Add User</button>
                    </div>
                </div>
            </div>

            <!-- EDIT USER MODAL -->
            <div id="editUserModal" class="fixed inset-0 bg-black/50 hidden z-50 flex items-center justify-center p-4 backdrop-blur-sm">
                <div class="bg-white rounded-xl shadow-2xl w-full max-w-md overflow-hidden border border-gray-100">
                    <div class="p-4 bg-gray-900 text-white flex items-center justify-between">
                        <h3 class="font-header font-bold text-sm tracking-wider uppercase">Edit User</h3>
                        <button onclick="closeEditUserModal()" class="text-gray-400 hover:text-white"><i class="fa-solid fa-xmark text-lg"></i></button>
                    </div>
                    <div class="p-5 space-y-4">
                        <div>
                            <label class="block text-xs font-bold text-gray-500 uppercase">User ID</label>
                            <input type="text" id="edit-user-id" readonly class="w-full mt-1 bg-gray-100 text-gray-500 border border-gray-200 rounded-lg p-2 text-sm font-mono">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-700 uppercase">Name</label>
                            <input type="text" id="edit-user-name" class="w-full mt-1 bg-white border border-gray-300 rounded-lg p-2 text-sm text-gray-900 focus:ring-2 focus:ring-indigo-500">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-700 uppercase">Role</label>
                            <select id="edit-user-role" class="w-full mt-1 bg-white border border-gray-300 rounded-lg p-2 text-sm text-gray-900 focus:ring-2 focus:ring-indigo-500">
                                <option value="Admin">Admin</option>
                                <option value="Manager">Manager</option>
                                <option value="Employee">Employee</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-700 uppercase">Status</label>
                            <select id="edit-user-status" class="w-full mt-1 bg-white border border-gray-300 rounded-lg p-2 text-sm text-gray-900 focus:ring-2 focus:ring-indigo-500">
                                <option value="Active">Active</option>
                                <option value="Inactive">Inactive</option>
                            </select>
                        </div>
                    </div>
                    <div class="bg-gray-50 px-5 py-3.5 border-t border-gray-100 flex justify-end space-x-2">
                        <button onclick="closeEditUserModal()" class="bg-white border border-gray-300 hover:bg-gray-100 text-gray-700 font-medium py-1.5 px-4 rounded-md text-xs transition">Cancel</button>
                        <button onclick="saveUserEdits()" class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-1.5 px-4 rounded-md text-xs transition shadow-xs">Save Updates</button>
                    </div>
                </div>
            </div>

            <!-- RECEIPT MODAL -->
            <div id="receiptModal" class="fixed inset-0 bg-black/50 hidden z-50 flex items-center justify-center p-4 backdrop-blur-sm">
                <div class="bg-white rounded-xl shadow-2xl w-full max-w-md overflow-hidden border border-gray-200">
                    <div class="p-4 bg-gray-900 text-white flex items-center justify-between rounded-t-xl">
                        <h3 class="font-header font-bold text-sm tracking-wider"><i class="fa-regular fa-receipt mr-2"></i>Receipt</h3>
                        <button onclick="closeReceiptModal()" class="text-gray-400 hover:text-white"><i class="fa-solid fa-xmark text-lg"></i></button>
                    </div>
                    <div class="p-4" id="receiptModalContent">
                        <!-- receipt content will be injected here -->
                    </div>
                    <div class="bg-gray-50 px-5 py-3.5 border-t border-gray-100 flex justify-end space-x-2">
                        <button onclick="closeReceiptModal()" class="bg-white border border-gray-300 hover:bg-gray-100 text-gray-700 font-medium py-1.5 px-4 rounded-md text-xs transition">Close</button>
                        <button onclick="printReceipt()" class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-1.5 px-4 rounded-md text-xs transition shadow-sm">Print Receipt</button>
                    </div>
                </div>
            </div>

        </div>
    </div>

    <!-- GLOBAL SCRIPTS -->
    <script>
        // Global data arrays
        var productsData = <?php echo json_encode($products); ?>;
        var usersData = <?php echo json_encode($users); ?>;
        var transactions = <?php echo json_encode($transactions); ?>;

        // ---- HELPER FUNCTIONS ----
        function arrayFillKeys(keys, value) {
            return keys.reduce(function(obj, key) { obj[key] = value; return obj; }, {});
        }

        // ---- UPDATE NAVIGATION HIGHLIGHT ----
        function updateActiveNav(page) {
            // Sidebar
            document.querySelectorAll('#sidebar-nav a').forEach(link => {
                const linkPage = link.getAttribute('data-page');
                if (linkPage === page) {
                    link.className = 'flex items-center px-4 py-2.5 text-sm font-medium rounded-lg transition bg-indigo-600 text-white';
                } else {
                    link.className = 'flex items-center px-4 py-2.5 text-sm font-medium rounded-lg transition text-gray-400 hover:bg-gray-800 hover:text-white';
                }
            });
            // Mobile nav
            document.querySelectorAll('#mobile-nav a').forEach(link => {
                const linkPage = link.getAttribute('data-page');
                if (linkPage === page) {
                    link.className = 'flex flex-col items-center justify-center flex-1 py-1 rounded-xl transition-all duration-200 text-white bg-indigo-600 font-bold scale-105 shadow-md shadow-indigo-600/30 mx-1';
                } else {
                    link.className = 'flex flex-col items-center justify-center flex-1 py-1 rounded-xl transition-all duration-200 text-gray-400 hover:text-gray-200';
                }
            });
            // Update header border color (optional)
            const header = document.getElementById('main-header');
            const colorMap = {
                'pos': 'indigo',
                'dashboard': 'purple',
                'products': 'blue',
                'users': 'green',
                'transactions': 'orange'
            };
            const color = colorMap[page] || 'gray';
            header.className = header.className.replace(/border-l-4 border-\w+-500/, 'border-l-4 border-' + color + '-500');
        }

        // ---- CALENDAR MODAL ----
        var activeChartId = null;

        function openCalendarModal(chartId) {
            activeChartId = chartId;
            document.getElementById('calendarModal').classList.remove('hidden');
            var today = new Date().toISOString().split('T')[0];
            document.getElementById('calendarDateInput').value = today;
            var chartName = chartId === 'weeklyChart' ? 'Weekly Business Performance' :
                            chartId === 'stockChart' ? 'Current Stock Levels' : 'Employee Performance';
            document.getElementById('calendarHelperText').textContent = 'Select a date to view data for the ' + chartName + ' chart.';
        }

        function closeCalendarModal() {
            document.getElementById('calendarModal').classList.add('hidden');
            activeChartId = null;
        }

        function applyCalendarDate() {
            var dateInput = document.getElementById('calendarDateInput');
            var selectedDate = dateInput.value;
            if (!selectedDate) {
                alert('Please select a date.');
                return;
            }
            closeCalendarModal();
            updateChartForDate(activeChartId, selectedDate);
        }

        function updateChartForDate(chartId, date) {
            if (chartId === 'weeklyChart') {
                var filtered = transactions.filter(function(t) { return t.created_at === date; });
                if (filtered.length === 0) {
                    alert('No transactions found for ' + date + '. Showing all data.');
                    if (typeof initWeeklyChart === 'function') initWeeklyChart();
                    return;
                }
                var days = ['Mon','Tue','Wed','Thu','Fri','Sat','Sun'];
                var newSalesData = arrayFillKeys(days, 0);
                var newProfitData = arrayFillKeys(days, 0);
                filtered.forEach(function(txn) {
                    var total_sales = txn.qty * txn.selling_price;
                    var total_capital = txn.qty * txn.cost_price;
                    var total_profit = total_sales - total_capital;
                    newSalesData[txn.day] = (newSalesData[txn.day] || 0) + total_sales;
                    newProfitData[txn.day] = (newProfitData[txn.day] || 0) + total_profit;
                });
                var ctx = document.getElementById('weeklyPerformanceChart');
                if (!ctx) return;
                var chartInstance = Chart.getChart('weeklyPerformanceChart');
                if (chartInstance) chartInstance.destroy();
                new Chart(ctx.getContext('2d'), {
                    type: 'bar',
                    data: {
                        labels: Object.keys(newSalesData),
                        datasets: [
                            { label: 'Gross Sales (₱)', data: Object.values(newSalesData), backgroundColor: 'rgba(79, 70, 229, 0.85)', borderRadius: 6 },
                            { label: 'Net Profit (₱)', data: Object.values(newProfitData), backgroundColor: 'rgba(13, 148, 136, 0.85)', borderRadius: 6 }
                        ]
                    },
                    options: { responsive: true, maintainAspectRatio: false }
                });
                var header = document.querySelector('#dynamic-content .bg-white .flex.items-center.justify-between h3');
                if (header) {
                    header.textContent = 'Weekly Business Performance - ' + date;
                }
            } else if (chartId === 'stockChart') {
                alert('Stock levels are not date‑dependent. Showing current data.');
                if (typeof initProductStockChart === 'function') initProductStockChart();
            } else if (chartId === 'employeeChart') {
                alert('Employee performance data is not date‑dependent. Showing current data.');
                if (typeof initEmployeeChart === 'function') initEmployeeChart();
            }
        }

        // ---- AJAX NAVIGATION ----
        document.addEventListener('click', function(e) {
            const link = e.target.closest('a[href*="?page="]');
            if (!link) return;
            const url = new URL(link.href);
            const page = url.searchParams.get('page');
            if (!page) return;
            e.preventDefault();

            history.pushState({ page: page }, '', link.href);
            loadPage(page);
        });

        window.addEventListener('popstate', function(e) {
            if (e.state && e.state.page) {
                loadPage(e.state.page);
            }
        });

        function loadPage(page) {
            const content = document.getElementById('dynamic-content');
            content.innerHTML = '<div class="p-6 text-center text-gray-500"><i class="fa-solid fa-spinner fa-spin mr-2"></i>Loading...</div>';

            fetch('?page=' + page + '&ajax=1', {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                }
            })
            .then(response => response.text())
            .then(html => {
                content.innerHTML = html;
                // Extract and re-execute scripts
                const scripts = content.querySelectorAll('script');
                scripts.forEach(oldScript => {
                    const newScript = document.createElement('script');
                    if (oldScript.src) {
                        newScript.src = oldScript.src;
                    } else {
                        newScript.textContent = oldScript.textContent;
                    }
                    document.head.appendChild(newScript);
                    oldScript.remove();
                });
                // Update navigation highlight
                updateActiveNav(page);
                // Initialize page
                initPage(page);
            })
            .catch(err => {
                content.innerHTML = '<div class="p-6 text-center text-red-500">Failed to load page.</div>';
                console.error(err);
            });
        }

        function initPage(page) {
            if (page === 'dashboard') {
                if (typeof initWeeklyChart === 'function') initWeeklyChart();
            } else if (page === 'products') {
                if (typeof initProductStockChart === 'function') initProductStockChart();
                if (typeof initPagination === 'function') {
                    initPagination('productTable', 'productPagination', 10);
                }
                if (typeof applyFilters === 'function') {
                    applyFilters('productTable', 'productPagination');
                }
                // Initialize calendar if present
                if (document.getElementById('calendarGrid')) {
                    renderCalendar(currentMonth, currentYear);
                }
            } else if (page === 'users') {
                if (typeof initEmployeeChart === 'function') initEmployeeChart();
                if (typeof applyFilters === 'function') {
                    applyFilters('userTable');
                }
            } else if (page === 'transactions') {
                if (typeof initPagination === 'function') {
                    initPagination('txnTable', 'txnPagination', 10);
                }
                if (typeof applyFilters === 'function') {
                    applyFilters('txnTable', 'txnPagination');
                }
            } else if (page === 'pos') {
                if (typeof renderCart === 'function') renderCart();
            }
        }

        // ---- PAGINATION ----
        const paginationState = {};

        function initPagination(tableId, containerId, rowsPerPage = 10) {
            const table = document.getElementById(tableId);
            if (!table) return;
            const tbody = table.querySelector('tbody');
            if (!tbody) return;
            const rows = Array.from(tbody.querySelectorAll('tr'));
            paginationState[tableId] = {
                rows: rows,
                rowsPerPage: rowsPerPage,
                currentPage: 1,
                filteredRows: rows.slice()
            };
            updatePagination(tableId, containerId);
        }

        function updatePagination(tableId, containerId) {
            const state = paginationState[tableId];
            if (!state) return;
            const { rows, rowsPerPage, currentPage, filteredRows } = state;
            const totalRows = filteredRows.length;
            const totalPages = Math.max(1, Math.ceil(totalRows / rowsPerPage));
            const start = (currentPage - 1) * rowsPerPage;
            const end = start + rowsPerPage;

            rows.forEach(row => row.style.display = 'none');
            filteredRows.slice(start, end).forEach(row => row.style.display = '');

            const container = document.getElementById(containerId);
            if (!container) return;
            container.innerHTML = renderPaginationControls(currentPage, totalPages, tableId, containerId);
        }

        function renderPaginationControls(currentPage, totalPages, tableId, containerId) {
            if (totalPages <= 1) return '';
            let html = '<nav class="flex items-center space-x-1">';
            html += `<button onclick="goToPage('${tableId}','${containerId}',1)" class="pagination-btn ${currentPage === 1 ? 'opacity-50 cursor-not-allowed' : ''}">First</button>`;
            const delta = 2;
            let pages = [];
            let startPage = Math.max(1, currentPage - delta);
            let endPage = Math.min(totalPages, currentPage + delta);
            if (startPage > 1) {
                pages.push(1);
                if (startPage > 2) pages.push('…');
            }
            for (let i = startPage; i <= endPage; i++) pages.push(i);
            if (endPage < totalPages) {
                if (endPage < totalPages - 1) pages.push('…');
                pages.push(totalPages);
            }
            pages.forEach(page => {
                if (page === '…') {
                    html += `<span class="px-2 text-gray-400">…</span>`;
                } else {
                    const active = page === currentPage ? 'active' : '';
                    html += `<button onclick="goToPage('${tableId}','${containerId}',${page})" class="pagination-btn ${active}">${page}</button>`;
                }
            });
            html += `<button onclick="goToPage('${tableId}','${containerId}',${totalPages})" class="pagination-btn ${currentPage === totalPages ? 'opacity-50 cursor-not-allowed' : ''}">Last</button>`;
            html += '</nav>';
            return html;
        }

        function goToPage(tableId, containerId, page) {
            const state = paginationState[tableId];
            if (!state) return;
            const totalRows = state.filteredRows.length;
            const totalPages = Math.max(1, Math.ceil(totalRows / state.rowsPerPage));
            if (page < 1 || page > totalPages) return;
            state.currentPage = page;
            updatePagination(tableId, containerId);
        }

        // ---- FILTER TABLE ----
        function filterTable(inputId, tableId, paginationContainerId = null) {
            const input = document.getElementById(inputId);
            if (!input) return;
            const filter = input.value.toLowerCase();
            const table = document.getElementById(tableId);
            if (!table) return;
            const tbody = table.querySelector('tbody');
            if (!tbody) return;
            const rows = Array.from(tbody.querySelectorAll('tr'));

            if (paginationState[tableId]) {
                const filtered = rows.filter(row => {
                    let match = false;
                    const cells = row.querySelectorAll('td');
                    cells.forEach(cell => {
                        const text = cell.textContent || cell.innerText;
                        if (text.toLowerCase().indexOf(filter) > -1) match = true;
                    });
                    return match;
                });
                paginationState[tableId].filteredRows = filtered;
                paginationState[tableId].currentPage = 1;
                if (paginationContainerId) {
                    updatePagination(tableId, paginationContainerId);
                } else {
                    rows.forEach(row => {
                        const match = filtered.includes(row);
                        row.style.display = match ? '' : 'none';
                    });
                }
            } else {
                rows.forEach(row => {
                    let match = false;
                    const cells = row.querySelectorAll('td');
                    cells.forEach(cell => {
                        const text = cell.textContent || cell.innerText;
                        if (text.toLowerCase().indexOf(filter) > -1) match = true;
                    });
                    row.style.display = match ? '' : 'none';
                });
            }
        }

        // ---- PILL FILTERS ----
        function togglePill(btn, tableId, paginationContainerId = null) {
            const colorMap = {
                'productTable': 'blue',
                'userTable': 'emerald',
                'txnTable': 'orange'
            };
            const color = colorMap[tableId] || 'indigo';
            const parent = btn.closest('div[id$="Filters"]');

            if (btn.dataset.filter === 'all') {
                if (parent) {
                    parent.querySelectorAll('.filter-pill:not([data-filter="all"])').forEach(p => {
                        p.classList.remove('active', `border-${color}-600`, `bg-${color}-600`, 'text-white', 'shadow-md');
                        p.classList.add('border-gray-300', 'bg-white', 'text-gray-700');
                        const icon = p.querySelector('i');
                        if (icon) icon.className = 'fa-regular fa-circle text-gray-400 text-xs';
                    });
                }
                btn.classList.add('active', `border-${color}-600`, `bg-${color}-600`, 'text-white', 'shadow-md');
                btn.classList.remove('border-gray-300', 'bg-white', 'text-gray-700');
                const icon = btn.querySelector('i');
                if (icon) icon.className = 'fa-regular fa-circle-dot text-white text-xs';
                resetFilters(tableId, paginationContainerId);
                return;
            }

            btn.classList.toggle('active');
            if (btn.classList.contains('active')) {
                btn.classList.add(`border-${color}-600`, `bg-${color}-600`, 'text-white', 'shadow-md');
                btn.classList.remove('border-gray-300', 'bg-white', 'text-gray-700');
                const icon = btn.querySelector('i');
                if (icon) icon.className = 'fa-regular fa-circle-dot text-white text-xs';
                if (parent) {
                    const allPill = parent.querySelector('.filter-pill[data-filter="all"]');
                    if (allPill && allPill.classList.contains('active')) {
                        allPill.classList.remove('active', `border-${color}-600`, `bg-${color}-600`, 'text-white', 'shadow-md');
                        allPill.classList.add('border-gray-300', 'bg-white', 'text-gray-700');
                        const allIcon = allPill.querySelector('i');
                        if (allIcon) allIcon.className = 'fa-regular fa-circle text-gray-400 text-xs';
                    }
                }
            } else {
                btn.classList.remove(`border-${color}-600`, `bg-${color}-600`, 'text-white', 'shadow-md');
                btn.classList.add('border-gray-300', 'bg-white', 'text-gray-700');
                const icon = btn.querySelector('i');
                if (icon) icon.className = 'fa-regular fa-circle text-gray-400 text-xs';
                if (parent) {
                    const anyActive = parent.querySelectorAll('.filter-pill.active:not([data-filter="all"])').length > 0;
                    if (!anyActive) {
                        const allPill = parent.querySelector('.filter-pill[data-filter="all"]');
                        if (allPill) {
                            allPill.classList.add('active', `border-${color}-600`, `bg-${color}-600`, 'text-white', 'shadow-md');
                            allPill.classList.remove('border-gray-300', 'bg-white', 'text-gray-700');
                            const allIcon = allPill.querySelector('i');
                            if (allIcon) allIcon.className = 'fa-regular fa-circle-dot text-white text-xs';
                            resetFilters(tableId, paginationContainerId);
                            return;
                        }
                    }
                }
            }
            applyFilters(tableId, paginationContainerId);
        }

        function resetFilters(tableId, paginationContainerId) {
            const table = document.getElementById(tableId);
            if (!table) return;
            const tbody = table.querySelector('tbody');
            if (!tbody) return;
            const rows = Array.from(tbody.querySelectorAll('tr'));
            if (paginationState[tableId]) {
                paginationState[tableId].filteredRows = rows.slice();
                paginationState[tableId].currentPage = 1;
                updatePagination(tableId, paginationContainerId);
            } else {
                rows.forEach(row => row.style.display = '');
            }
            const searchInput = document.getElementById(tableId.replace('Table', 'Search'));
            if (searchInput) {
                searchInput.value = '';
                filterTable(searchInput.id, tableId, paginationContainerId);
            }
        }

        function applyFilters(tableId, paginationContainerId = null) {
            const table = document.getElementById(tableId);
            if (!table) return;
            const tbody = table.querySelector('tbody');
            if (!tbody) return;
            const rows = Array.from(tbody.querySelectorAll('tr'));

            const filterPills = document.querySelectorAll(`#${tableId.replace('Table', 'Filters')} .filter-pill.active:not([data-filter="all"])`);
            const filters = {};
            filterPills.forEach(pill => {
                const type = pill.dataset.filter;
                const value = pill.dataset.value;
                if (!filters[type]) filters[type] = [];
                filters[type].push(value);
            });

            const filtered = rows.filter(row => {
                let passes = true;
                for (const [type, values] of Object.entries(filters)) {
                    const rowValue = row.dataset[type];
                    if (!rowValue || !values.includes(rowValue)) {
                        passes = false;
                        break;
                    }
                }
                return passes;
            });

            const searchInput = document.getElementById(tableId.replace('Table', 'Search'));
            let searchFiltered = filtered;
            if (searchInput && searchInput.value.trim() !== '') {
                const query = searchInput.value.toLowerCase();
                searchFiltered = filtered.filter(row => {
                    let match = false;
                    const cells = row.querySelectorAll('td');
                    cells.forEach(cell => {
                        const text = cell.textContent || cell.innerText;
                        if (text.toLowerCase().indexOf(query) > -1) match = true;
                    });
                    return match;
                });
            }

            if (paginationState[tableId]) {
                paginationState[tableId].filteredRows = searchFiltered;
                paginationState[tableId].currentPage = 1;
                updatePagination(tableId, paginationContainerId);
            } else {
                rows.forEach(row => {
                    row.style.display = searchFiltered.includes(row) ? '' : 'none';
                });
            }
        }

        // ---- PRODUCT CRUD ----
        function openAddProductModal() {
            document.getElementById('addProductModal').classList.remove('hidden');
            ['add-sku','add-name','add-category','add-cost','add-price','add-stock','add-threshold'].forEach(id => {
                document.getElementById(id).value = '';
            });
            // Auto-generate SKU
            const skuInput = document.getElementById('add-sku');
            if (skuInput) {
                skuInput.value = generateNextSKU();
                skuInput.readOnly = true;
            }
        }

        function closeAddProductModal() {
            document.getElementById('addProductModal').classList.add('hidden');
        }

        function saveNewProduct() {
            const sku = document.getElementById('add-sku').value.trim();
            const name = document.getElementById('add-name').value.trim();
            const category = document.getElementById('add-category').value.trim();
            const cost = parseFloat(document.getElementById('add-cost').value);
            const price = parseFloat(document.getElementById('add-price').value);
            const stock = parseInt(document.getElementById('add-stock').value);
            const threshold = parseInt(document.getElementById('add-threshold').value);
            if (!sku || !name || !category || isNaN(cost) || isNaN(price) || isNaN(stock) || isNaN(threshold)) {
                alert('Please fill in all fields correctly.');
                return;
            }
            const newProduct = { sku, name, category, cost_price: cost, selling_price: price, stock, low_stock_threshold: threshold };
            productsData.push(newProduct);
            renderProductTable();
            if (typeof initProductStockChart === 'function') initProductStockChart();
            if (typeof initPagination === 'function') {
                initPagination('productTable', 'productPagination', 10);
            }
            closeAddProductModal();
        }

        function renderProductTable() {
            const tbody = document.querySelector('#productTable tbody');
            if (!tbody) return;
            tbody.innerHTML = '';
            productsData.forEach(prod => {
                const is_low = prod.stock <= prod.low_stock_threshold;
                const statusHtml = prod.stock == 0 
                    ? '<span class="px-2 py-0.5 text-xs font-bold rounded bg-red-100 text-red-800">Out of Stock</span>'
                    : (is_low ? '<span class="px-2 py-0.5 text-xs font-bold rounded bg-amber-100 text-amber-800">Low Stock</span>' : '<span class="px-2 py-0.5 text-xs font-bold rounded bg-green-100 text-green-800">Healthy</span>');
                const tr = document.createElement('tr');
                tr.id = 'row-' + prod.sku;
                tr.setAttribute('data-category', prod.category);
                tr.innerHTML = `
                    <td class="px-6 py-4 font-mono text-xs text-gray-500">${prod.sku}</td>
                    <td class="px-6 py-4 font-header font-medium text-gray-900 product-name">${prod.name}</td>
                    <td class="px-6 py-4 text-gray-500 product-category">${prod.category}</td>
                    <td class="px-6 py-4 product-cost">₱${prod.cost_price.toFixed(2)}</td>
                    <td class="px-6 py-4 product-price">₱${prod.selling_price.toFixed(2)}</td>
                    <td class="px-6 py-4 font-bold text-gray-800">${prod.stock} <span class="text-xs text-gray-400 font-normal">pcs</span></td>
                    <td class="px-6 py-4">${statusHtml}</td>
                    <td class="px-6 py-4 text-sm text-right space-x-2 whitespace-nowrap">
                        <button onclick="openEditProductModal('${prod.sku}')" class="text-indigo-600 hover:text-indigo-900 bg-indigo-50 hover:bg-indigo-100 font-medium rounded-md px-2.5 py-1.5 transition text-xs">Edit</button>
                        <button onclick="deleteProduct('${prod.sku}')" class="text-rose-600 hover:text-rose-900 bg-rose-50 hover:bg-rose-100 font-medium rounded-md px-2.5 py-1.5 transition text-xs">Delete</button>
                    </td>
                `;
                tbody.appendChild(tr);
            });
            // Update stats
            const totalProducts = productsData.length;
            const totalStock = productsData.reduce((sum, p) => sum + p.stock, 0);
            const totalCountEl = document.getElementById('total-products-count');
            if (totalCountEl) totalCountEl.textContent = totalProducts;
            const stockCountEl = document.getElementById('total-stock-count');
            if (stockCountEl) stockCountEl.textContent = totalStock;
        }

        function openEditProductModal(sku) {
            const prod = productsData.find(p => p.sku === sku);
            if (!prod) return;
            document.getElementById('edit-sku').value = prod.sku;
            document.getElementById('edit-name').value = prod.name;
            document.getElementById('edit-cost').value = prod.cost_price;
            document.getElementById('edit-price').value = prod.selling_price;
            document.getElementById('editProductModal').classList.remove('hidden');
        }
        function closeEditProductModal() {
            document.getElementById('editProductModal').classList.add('hidden');
        }
        function saveProductEdits() {
            const sku = document.getElementById('edit-sku').value;
            const newName = document.getElementById('edit-name').value;
            const newCost = parseFloat(document.getElementById('edit-cost').value);
            const newPrice = parseFloat(document.getElementById('edit-price').value);
            if (!newName || isNaN(newCost) || isNaN(newPrice)) {
                alert('Please enter valid data.');
                return;
            }
            const product = productsData.find(p => p.sku === sku);
            if (product) {
                product.name = newName;
                product.cost_price = newCost;
                product.selling_price = newPrice;
                renderProductTable();
                if (typeof initProductStockChart === 'function') initProductStockChart();
                if (typeof initPagination === 'function') {
                    initPagination('productTable', 'productPagination', 10);
                }
            }
            closeEditProductModal();
        }

        function deleteProduct(sku) {
            if (confirm(`Delete SKU ${sku}?`)) {
                productsData = productsData.filter(p => p.sku !== sku);
                renderProductTable();
                if (typeof initProductStockChart === 'function') initProductStockChart();
                if (typeof initPagination === 'function') {
                    initPagination('productTable', 'productPagination', 10);
                }
            }
        }

        // ---- USER CRUD ----
        function openAddUserModal() {
            document.getElementById('addUserModal').classList.remove('hidden');
            document.getElementById('add-user-name').value = '';
            document.getElementById('add-user-role').value = 'Employee';
            document.getElementById('add-user-status').value = 'Active';
        }
        function closeAddUserModal() {
            document.getElementById('addUserModal').classList.add('hidden');
        }
        function saveNewUser() {
            const name = document.getElementById('add-user-name').value.trim();
            const role = document.getElementById('add-user-role').value;
            const status = document.getElementById('add-user-status').value;
            if (!name) {
                alert('Please enter a name.');
                return;
            }
            const newId = usersData.length ? Math.max(...usersData.map(u => u.id)) + 1 : 1;
            const now = new Date().toISOString().split('T')[0];
            const newUser = {
                id: newId,
                name: name,
                role: role,
                status: status,
                created_at: now,
                updated_at: now
            };
            usersData.push(newUser);
            renderUserTable();
            closeAddUserModal();
        }

        function renderUserTable() {
            const tbody = document.getElementById('userTableBody');
            if (!tbody) return;
            tbody.innerHTML = '';
            usersData.forEach(user => {
                const roleClass = user.role === 'Admin' ? 'bg-purple-100 text-purple-800' :
                                  (user.role === 'Manager' ? 'bg-blue-100 text-blue-800' : 'bg-gray-100 text-gray-800');
                const tr = document.createElement('tr');
                tr.id = 'user-' + user.id;
                tr.setAttribute('data-role', user.role);
                tr.innerHTML = `
                    <td class="px-6 py-4 font-header font-medium text-gray-900 user-name">${user.name}</td>
                    <td class="px-6 py-4 user-role"><span class="px-2 py-1 text-xs font-bold rounded-md ${roleClass}">${user.role}</span></td>
                    <td class="px-6 py-4 text-green-600 font-medium user-status">${user.status}</td>
                    <td class="px-6 py-4 text-gray-500 text-xs font-mono user-created-at">${user.created_at}</td>
                    <td class="px-6 py-4 text-gray-500 text-xs font-mono user-updated-at">${user.updated_at}</td>
                    <td class="px-6 py-4 text-sm text-right space-x-2 whitespace-nowrap">
                        <button onclick="openEditUserModal(${user.id})" class="text-indigo-600 hover:text-indigo-900 bg-indigo-50 hover:bg-indigo-100 font-medium rounded-md px-2.5 py-1.5 transition text-xs">Edit</button>
                        <button onclick="deleteUser(${user.id})" class="text-rose-600 hover:text-rose-900 bg-rose-50 hover:bg-rose-100 font-medium rounded-md px-2.5 py-1.5 transition text-xs">Delete</button>
                    </td>
                `;
                tbody.appendChild(tr);
            });
            // Update stats
            const total = usersData.length;
            const admins = usersData.filter(u => u.role === 'Admin').length;
            const managers = usersData.filter(u => u.role === 'Manager').length;
            const employees = usersData.filter(u => u.role === 'Employee').length;
            document.getElementById('total-users-count').textContent = total;
            document.getElementById('total-admins-count').textContent = admins;
            document.getElementById('total-managers-count').textContent = managers;
            document.getElementById('total-employees-count').textContent = employees;
        }

        function openEditUserModal(id) {
            const user = usersData.find(u => u.id === id);
            if (!user) return;
            document.getElementById('edit-user-id').value = user.id;
            document.getElementById('edit-user-name').value = user.name;
            document.getElementById('edit-user-role').value = user.role;
            document.getElementById('edit-user-status').value = user.status;
            document.getElementById('editUserModal').classList.remove('hidden');
        }
        function closeEditUserModal() {
            document.getElementById('editUserModal').classList.add('hidden');
        }
        function saveUserEdits() {
            const id = parseInt(document.getElementById('edit-user-id').value);
            const name = document.getElementById('edit-user-name').value.trim();
            const role = document.getElementById('edit-user-role').value;
            const status = document.getElementById('edit-user-status').value;
            if (!name) {
                alert('Please enter a name.');
                return;
            }
            const user = usersData.find(u => u.id === id);
            if (user) {
                user.name = name;
                user.role = role;
                user.status = status;
                user.updated_at = new Date().toISOString().split('T')[0];
                renderUserTable();
                closeEditUserModal();
            }
        }

        function deleteUser(id) {
            const user = usersData.find(u => u.id === id);
            if (!user) return;
            if (confirm(`Delete user "${user.name}"?`)) {
                usersData = usersData.filter(u => u.id !== id);
                renderUserTable();
            }
        }

        // ---- BARCODE GENERATION ----
        function generateBarcode(sku) {
            if (!sku) {
                alert('SKU is empty. Please enter a product SKU.');
                return;
            }
            // Using barcode.tec-it.com free API (Code128)
            const url = 'https://barcode.tec-it.com/barcode.ashx?data=' + encodeURIComponent(sku) + '&code=Code128&dpi=96';
            window.open(url, '_blank');
        }

        function generateBarcodeFromInput(inputId) {
            const input = document.getElementById(inputId);
            if (!input) return;
            const sku = input.value.trim();
            generateBarcode(sku);
        }

        // ---- EXPORT ALL BARCODES ----
        function exportAllBarcodes() {
            if (productsData.length === 0) {
                alert('No products to export.');
                return;
            }
            var printWindow = window.open('', '_blank', 'width=800,height=600');
            if (!printWindow) {
                alert('Please allow pop-ups for this site.');
                return;
            }
            var html = `
            <!DOCTYPE html>
            <html>
            <head><title>Product Barcodes</title>
            <style>
                body { font-family: Arial, sans-serif; padding: 20px; }
                h1 { text-align: center; }
                .barcode-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 20px; margin-top: 20px; }
                .barcode-item { text-align: center; border: 1px solid #ddd; padding: 10px; border-radius: 8px; }
                .barcode-item img { max-width: 100%; height: auto; }
                .barcode-item .sku { font-weight: bold; margin-top: 5px; }
                @media print { .no-print { display: none; } }
            </style>
            </head>
            <body>
                <h1>Product Barcodes</h1>
                <button onclick="window.print()" class="no-print" style="padding:8px 16px; background:#4f46e5; color:white; border:none; border-radius:4px; cursor:pointer;">Print / Save as PDF</button>
                <div class="barcode-grid">
            `;
            productsData.forEach(function(product) {
                var sku = encodeURIComponent(product.sku);
                var url = 'https://barcode.tec-it.com/barcode.ashx?data=' + sku + '&code=Code128&dpi=96';
                html += `
                    <div class="barcode-item">
                        <img src="${url}" alt="Barcode for ${product.sku}" style="max-width:100%;">
                        <div class="sku">${product.sku}</div>
                        <div style="font-size:12px; color:#555;">${product.name}</div>
                    </div>
                `;
            });
            html += `
                </div>
                <script>
                    // Wait for all images to load before enabling print
                    var images = document.querySelectorAll('img');
                    var loaded = 0;
                    var total = images.length;
                    images.forEach(function(img) {
                        if (img.complete) loaded++;
                        else img.onload = function() { loaded++; if(loaded === total) setTimeout(function() { window.print(); }, 500); };
                    });
                    // Fallback: print after 3 seconds even if some images fail
                    setTimeout(function() { window.print(); }, 3000);
                <\/script>
            </body>
            </html>`;
            printWindow.document.write(html);
            printWindow.document.close();
        }

        // ---- CALENDAR EVENTS ----
        var calendarEvents = {
            '2026-07-15': ['Restock keyboards', 'Meeting with supplier'],
            '2026-07-20': ['Inventory audit']
        };

        var currentMonth = new Date().getMonth();
        var currentYear = new Date().getFullYear();

        function renderCalendar(month, year) {
            const grid = document.getElementById('calendarGrid');
            if (!grid) return;
            grid.innerHTML = '';
            // Header days
            ['Sun','Mon','Tue','Wed','Thu','Fri','Sat'].forEach(day => {
                const div = document.createElement('div');
                div.className = 'font-bold text-gray-600 py-2';
                div.textContent = day;
                grid.appendChild(div);
            });

            const firstDay = new Date(year, month, 1).getDay();
            const daysInMonth = new Date(year, month + 1, 0).getDate();

            // Blank cells
            for (let i = 0; i < firstDay; i++) {
                const blank = document.createElement('div');
                blank.className = 'py-2';
                grid.appendChild(blank);
            }

            for (let day = 1; day <= daysInMonth; day++) {
                const cell = document.createElement('div');
                const dateStr = year + '-' + String(month + 1).padStart(2, '0') + '-' + String(day).padStart(2, '0');
                const events = calendarEvents[dateStr] || [];
                const hasEvent = events.length > 0;
                cell.className = `py-2 border border-gray-200 rounded-lg cursor-pointer hover:bg-indigo-50 transition relative ${hasEvent ? 'has-event' : ''}`;
                cell.innerHTML = `
                    <div class="font-medium">${day}</div>
                    ${hasEvent ? `<div class="absolute top-0 right-0 w-2 h-2 bg-green-500 rounded-full m-1"></div>` : ''}
                `;
                cell.addEventListener('click', function() {
                    showEventDetails(dateStr);
                });
                grid.appendChild(cell);
            }

            const monthYear = document.getElementById('calendarMonthYear');
            if (monthYear) monthYear.textContent = new Date(year, month).toLocaleString('en', { month: 'long', year: 'numeric' });
        }

        function changeMonth(delta) {
            currentMonth += delta;
            if (currentMonth < 0) { currentMonth = 11; currentYear--; }
            if (currentMonth > 11) { currentMonth = 0; currentYear++; }
            renderCalendar(currentMonth, currentYear);
            // Clear details when switching months
            clearEventDetails();
        }

        // ---- EVENT DETAILS PANEL ----
        function showEventDetails(dateStr) {
            const detailsPanel = document.getElementById('eventDetails');
            const selectedDateDisplay = document.getElementById('selectedDateDisplay');
            const eventList = document.getElementById('eventList');
            const events = calendarEvents[dateStr] || [];
            selectedDateDisplay.textContent = dateStr;
            if (events.length === 0) {
                eventList.innerHTML = '<div class="text-gray-500 text-sm">No events for this day.</div>';
            } else {
                eventList.innerHTML = events.map((e, index) => `
                    <div class="flex justify-between items-center bg-white p-2 rounded border border-gray-200">
                        <span>${e}</span>
                        <button onclick="deleteEvent('${dateStr}', '${e}')" class="text-red-500 hover:text-red-700 text-sm">&times;</button>
                    </div>
                `).join('');
            }
            detailsPanel.classList.remove('hidden');
        }

        function clearEventDetails() {
            document.getElementById('eventDetails').classList.add('hidden');
            document.getElementById('eventList').innerHTML = '';
        }

        // ---- DELETE EVENT ----
        function deleteEvent(dateStr, eventText) {
            if (calendarEvents[dateStr]) {
                calendarEvents[dateStr] = calendarEvents[dateStr].filter(e => e !== eventText);
                if (calendarEvents[dateStr].length === 0) {
                    delete calendarEvents[dateStr];
                    // If no events left for this date, clear details panel
                    const detailsPanel = document.getElementById('eventDetails');
                    if (!detailsPanel.classList.contains('hidden')) {
                        const selectedDateDisplay = document.getElementById('selectedDateDisplay');
                        if (selectedDateDisplay.textContent === dateStr) {
                            clearEventDetails();
                        }
                    }
                } else {
                    // Re-render details for this date
                    showEventDetails(dateStr);
                }
                renderCalendar(currentMonth, currentYear);
            }
        }

        // ---- ADD EVENT MODAL ----
        function openAddEventModal(dateStr) {
            document.getElementById('eventDate').value = dateStr;
            document.getElementById('eventDescription').value = '';
            document.getElementById('addEventModal').classList.remove('hidden');
        }

        function closeAddEventModal() {
            document.getElementById('addEventModal').classList.add('hidden');
        }

        function saveEvent() {
            const date = document.getElementById('eventDate').value;
            const desc = document.getElementById('eventDescription').value.trim();
            if (!desc) {
                alert('Please enter an event description.');
                return;
            }
            if (!calendarEvents[date]) calendarEvents[date] = [];
            calendarEvents[date].push(desc);
            closeAddEventModal();
            renderCalendar(currentMonth, currentYear);
            // Optionally show details for the updated date
            showEventDetails(date);
        }

        // ---- AUTO-GENERATE SKU ----
        function generateNextSKU() {
            const existingSkus = productsData.map(p => p.sku);
            let maxNum = 0;
            existingSkus.forEach(sku => {
                const parts = sku.split('-');
                if (parts.length === 2 && !isNaN(parts[1])) {
                    const num = parseInt(parts[1], 10);
                    if (num > maxNum) maxNum = num;
                }
            });
            const nextNum = maxNum + 1;
            const padded = String(nextNum).padStart(4, '0');
            return 'PROD-' + padded;
        }

        // ---- OVERRIDE openAddProductModal to auto-fill SKU ----
        if (typeof originalOpenAddProductModal === 'undefined') {
            var originalOpenAddProductModal = openAddProductModal;
        }
        openAddProductModal = function() {
            originalOpenAddProductModal();
            const skuInput = document.getElementById('add-sku');
            if (skuInput) {
                skuInput.value = generateNextSKU();
                skuInput.readOnly = true;
            }
        };

        // ---- Safety guard: ensure function exists ----
        if (typeof openAddProductModal !== 'function') {
            window.openAddProductModal = function() {
                document.getElementById('addProductModal').classList.remove('hidden');
            };
        }

        // ---- Attach event listener ----
        document.getElementById('addProductBtn')?.addEventListener('click', openAddProductModal);

        // ---- HIDE SPLASH SCREEN ----
        function hideSplash() {
            const splash = document.getElementById('splash-screen');
            if (splash) {
                splash.style.opacity = '0';
                setTimeout(() => {
                    splash.style.display = 'none';
                }, 1000);
            }
        }

        window.addEventListener('load', function() {
            setTimeout(hideSplash, 1500);
        });
        // Fallback: hide after 4 seconds if load event never fires
        setTimeout(hideSplash, 4000);

        // ---- INIT ON DOM READY ----
        document.addEventListener("DOMContentLoaded", function() {
            // Set date
            const options = { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' };
            const el = document.getElementById('browser-date');
            if (el) el.innerHTML =
                `<i class="fa-regular fa-calendar-days mr-1.5 text-indigo-500"></i> ${new Date().toLocaleDateString("en-US", options)}`;

            // Initialize navigation highlight for initial page
            const currentPage = new URLSearchParams(window.location.search).get('page') || 'pos';
            updateActiveNav(currentPage);

            // Initialize pagination for tables that have a pagination container
            const paginationContainers = ['productPagination', 'txnPagination'];
            paginationContainers.forEach(id => {
                const container = document.getElementById(id);
                if (container) {
                    let tableId = '';
                    if (id === 'productPagination') tableId = 'productTable';
                    else if (id === 'txnPagination') tableId = 'txnTable';
                    if (tableId) {
                        initPagination(tableId, id, 10);
                    }
                }
            });

            // Initialize the current page
            initPage(currentPage);
        });

        // Override filterTable to also respect pill filters
        const originalFilterTable = filterTable;
        filterTable = function(inputId, tableId, paginationContainerId = null) {
            originalFilterTable(inputId, tableId, paginationContainerId);
            applyFilters(tableId, paginationContainerId);
        };
    </script>

</body>
</html>