<?php
/**
 * Expense Management
 * Add and manage business expenses for P&L tracking
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/helpers/functions.php';

requireAdmin();

$pageTitle = 'Expense Management';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    try {
        $db = Database::getInstance();
        
        switch ($_POST['action']) {
            case 'add_expense':
                $expenseDate = $_POST['expense_date'];
                $category = $_POST['category'];
                $description = trim($_POST['description']);
                $amount = floatval($_POST['amount']);
                $vendor = trim($_POST['vendor'] ?? '');
                $referenceNo = trim($_POST['reference_no'] ?? '');
                $notes = trim($_POST['notes'] ?? '');
                
                if (empty($expenseDate) || empty($category) || empty($description) || $amount <= 0) {
                    setFlashMessage('error', 'Please fill in all required fields with valid values.');
                } else {
                    $db->query("
                        INSERT INTO expenses (expense_date, category, description, amount, vendor, reference_no, notes, created_by)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                    ", [$expenseDate, $category, $description, $amount, $vendor, $referenceNo, $notes, $_SESSION['user_id']]);
                    
                    setFlashMessage('success', 'Expense added successfully.');
                }
                break;
                
            case 'delete_expense':
                $expenseId = intval($_POST['expense_id']);
                $db->query("DELETE FROM expenses WHERE id = ?", [$expenseId]);
                setFlashMessage('success', 'Expense deleted successfully.');
                break;
        }
        
        header('Location: ' . $_SERVER['PHP_SELF']);
        exit;
        
    } catch (Exception $e) {
        setFlashMessage('error', 'Error: ' . $e->getMessage());
    }
}

// Get expenses for current month
try {
    $db = Database::getInstance();
    $currentMonth = date('Y-m');
    
    $expenses = $db->fetchAll("
        SELECT e.*, u.name as created_by_name
        FROM expenses e
        LEFT JOIN users u ON e.created_by = u.id
        WHERE DATE_FORMAT(e.expense_date, '%Y-%m') = ?
        ORDER BY e.expense_date DESC, e.created_at DESC
    ", [$currentMonth]);
    
    // Calculate totals by category
    $categoryTotals = $db->fetchAll("
        SELECT category, SUM(amount) as total_amount, COUNT(*) as count
        FROM expenses
        WHERE DATE_FORMAT(expense_date, '%Y-%m') = ?
        GROUP BY category
        ORDER BY total_amount DESC
    ", [$currentMonth]);
    
} catch (Exception $e) {
    $error = $e->getMessage();
    $expenses = [];
    $categoryTotals = [];
}

include __DIR__ . '/../app/views/header.php';
?>

<div class="flex items-center justify-between mb-6">
  <div>
    <h1 class="text-2xl font-bold text-gray-900 flex items-center"><i class="bi bi-receipt mr-2 text-primary-600"></i>Expense Management</h1>
    <p class="text-sm text-gray-500">Track and manage business expenses for P&L reporting</p>
  </div>
  <div class="flex space-x-2">
    <a href="<?php echo SITE_URL; ?>profit_loss_statement.php" class="inline-flex items-center px-4 py-2 text-sm font-medium text-white bg-purple-600 hover:bg-purple-700 rounded-md transition-colors">
      <i class="bi bi-calculator mr-2"></i>View P&L Report
    </a>
    <button type="button" class="inline-flex items-center px-4 py-2 text-sm font-medium text-white bg-green-600 hover:bg-green-700 rounded-md transition-colors" data-bs-toggle="modal" data-bs-target="#addExpenseModal">
      <i class="bi bi-plus-circle mr-2"></i>Add Expense
    </button>
  </div>
</div>

<?php displayFlashMessage(); ?>
<?php if (!empty($error)): ?>
  <div class="mb-4 rounded-md bg-red-50 p-4 text-sm text-red-700 border border-red-200"><i class="bi bi-exclamation-triangle mr-2"></i><?php echo htmlspecialchars($error); ?></div>
<?php endif; ?>

<!-- Summary Cards -->
<div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6">
  <div class="bg-white border border-gray-200 rounded-lg p-4">
    <div class="flex items-center">
      <div class="flex-shrink-0">
        <i class="bi bi-calendar-month text-2xl text-blue-600"></i>
      </div>
      <div class="ml-4">
        <p class="text-sm font-medium text-gray-500">Current Month</p>
        <p class="text-lg font-semibold text-gray-900"><?php echo date('F Y'); ?></p>
      </div>
    </div>
  </div>
  
  <div class="bg-white border border-gray-200 rounded-lg p-4">
    <div class="flex items-center">
      <div class="flex-shrink-0">
        <i class="bi bi-receipt text-2xl text-green-600"></i>
      </div>
      <div class="ml-4">
        <p class="text-sm font-medium text-gray-500">Total Expenses</p>
        <p class="text-lg font-semibold text-gray-900">₱<?php echo number_format(array_sum(array_column($categoryTotals, 'total_amount')), 2); ?></p>
      </div>
    </div>
  </div>
  
  <div class="bg-white border border-gray-200 rounded-lg p-4">
    <div class="flex items-center">
      <div class="flex-shrink-0">
        <i class="bi bi-list-ul text-2xl text-purple-600"></i>
      </div>
      <div class="ml-4">
        <p class="text-sm font-medium text-gray-500">Total Entries</p>
        <p class="text-lg font-semibold text-gray-900"><?php echo count($expenses); ?></p>
      </div>
    </div>
  </div>
  
  <div class="bg-white border border-gray-200 rounded-lg p-4">
    <div class="flex items-center">
      <div class="flex-shrink-0">
        <i class="bi bi-tags text-2xl text-orange-600"></i>
      </div>
      <div class="ml-4">
        <p class="text-sm font-medium text-gray-500">Categories</p>
        <p class="text-lg font-semibold text-gray-900"><?php echo count($categoryTotals); ?></p>
      </div>
    </div>
  </div>
</div>

<!-- Category Summary -->
<?php if (!empty($categoryTotals)): ?>
<div class="bg-white border border-gray-200 rounded-lg mb-6">
  <div class="px-4 py-3 border-b border-gray-200">
    <h3 class="text-sm font-medium text-gray-800">Expense Summary by Category</h3>
  </div>
  <div class="p-4">
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
      <?php foreach ($categoryTotals as $category): ?>
        <div class="bg-gray-50 rounded-lg p-3">
          <div class="flex items-center justify-between">
            <div>
              <p class="text-sm font-medium text-gray-900"><?php echo ucwords(str_replace('_', ' ', $category['category'])); ?></p>
              <p class="text-xs text-gray-500"><?php echo $category['count']; ?> entries</p>
            </div>
            <div class="text-right">
              <p class="text-sm font-semibold text-gray-900">₱<?php echo number_format($category['total_amount'], 2); ?></p>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>
<?php endif; ?>

<!-- Expenses Table -->
<div class="bg-white border border-gray-200 rounded-lg">
  <div class="px-4 py-3 border-b border-gray-200">
    <h3 class="text-sm font-medium text-gray-800">Recent Expenses</h3>
  </div>
  <div class="p-4">
    <?php if (empty($expenses)): ?>
      <div class="text-center py-8">
        <i class="bi bi-receipt text-4xl text-gray-400 mb-4"></i>
        <h3 class="text-lg font-medium text-gray-900 mb-2">No expenses recorded</h3>
        <p class="text-gray-500 mb-4">Start tracking your business expenses to generate accurate P&L reports.</p>
        <button type="button" class="inline-flex items-center px-4 py-2 border border-transparent rounded-md shadow-sm text-sm font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500" data-bs-toggle="modal" data-bs-target="#addExpenseModal">
          <i class="bi bi-plus-circle mr-2"></i>Add First Expense
        </button>
      </div>
    <?php else: ?>
      <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
          <thead class="bg-gray-50">
            <tr>
              <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Date</th>
              <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Category</th>
              <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Description</th>
              <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Vendor</th>
              <th class="px-3 py-2 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Amount</th>
              <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Reference</th>
              <th class="px-3 py-2 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
            </tr>
          </thead>
          <tbody class="bg-white divide-y divide-gray-200">
            <?php foreach ($expenses as $expense): ?>
              <tr class="hover:bg-gray-50">
                <td class="px-3 py-2 whitespace-nowrap text-sm text-gray-900"><?php echo date('M d, Y', strtotime($expense['expense_date'])); ?></td>
                <td class="px-3 py-2 whitespace-nowrap text-sm text-gray-900"><?php echo ucwords(str_replace('_', ' ', $expense['category'])); ?></td>
                <td class="px-3 py-2 text-sm text-gray-900"><?php echo htmlspecialchars($expense['description']); ?></td>
                <td class="px-3 py-2 text-sm text-gray-900"><?php echo htmlspecialchars($expense['vendor']); ?></td>
                <td class="px-3 py-2 whitespace-nowrap text-sm text-gray-900 text-right">₱<?php echo number_format($expense['amount'], 2); ?></td>
                <td class="px-3 py-2 text-sm text-gray-900"><?php echo htmlspecialchars($expense['reference_no']); ?></td>
                <td class="px-3 py-2 whitespace-nowrap text-center">
                  <button type="button" onclick="deleteExpense(<?php echo $expense['id']; ?>)" class="text-red-600 hover:text-red-900 text-sm">
                    <i class="bi bi-trash"></i>
                  </button>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>

<!-- Add Expense Modal -->
<div class="modal fade" id="addExpenseModal" tabindex="-1" aria-labelledby="addExpenseModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <div class="modal-content rounded-xl border-0 shadow-2xl">
      <!-- Modal Header -->
      <div class="modal-header bg-gradient-to-r from-blue-600 to-blue-700 text-white rounded-t-xl px-6 py-4">
        <h5 class="modal-title text-lg font-semibold flex items-center" id="addExpenseModalLabel">
          <i class="bi bi-plus-circle mr-2"></i>
          Add New Expense
        </h5>
        <button type="button" class="text-white hover:text-gray-200 focus:outline-none focus:text-gray-200 transition-colors duration-200" data-bs-dismiss="modal" aria-label="Close">
          <i class="bi bi-x-lg text-xl"></i>
        </button>
      </div>
      
      <!-- Modal Body -->
      <form method="POST" id="addExpenseForm">
        <div class="modal-body px-6 py-6">
          <input type="hidden" name="action" value="add_expense">
          
          <!-- First Row: Date and Category -->
          <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
            <!-- Expense Date -->
            <div class="space-y-2">
              <label for="expense_date" class="block text-sm font-semibold text-gray-700">
                <i class="bi bi-calendar3 mr-1 text-blue-600"></i>
                Expense Date <span class="text-red-500">*</span>
              </label>
              <div class="relative">
                <input 
                  type="date" 
                  id="expense_date" 
                  name="expense_date" 
                  value="<?php echo date('Y-m-d'); ?>" 
                  class="w-full px-4 py-3 border border-gray-300 rounded-lg shadow-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-all duration-200 text-sm font-medium" 
                  required
                >
              </div>
            </div>
            
            <!-- Category -->
            <div class="space-y-2">
              <label for="category" class="block text-sm font-semibold text-gray-700">
                <i class="bi bi-tags mr-1 text-purple-600"></i>
                Category <span class="text-red-500">*</span>
              </label>
              <div class="relative">
                <select 
                  id="category" 
                  name="category" 
                  class="w-full px-4 py-3 border border-gray-300 rounded-lg shadow-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-all duration-200 text-sm font-medium appearance-none bg-white" 
                  required
                >
                  <option value="">Select Category</option>
                  <option value="communication">Communication</option>
                  <option value="water_expense">Water Expense</option>
                  <option value="electricity_expense">Electricity Expense</option>
                  <option value="salaries_wages">Salaries and Wages</option>
                  <option value="thirteenth_month">13th Month Pay</option>
                  <option value="sss_phic_hdmf">SSS, PHIC, HDMF Expense</option>
                  <option value="repairs_maintenance">Repairs and Maintenance</option>
                  <option value="taxes_licenses">Taxes and Licenses</option>
                  <option value="transportation">Transportation</option>
                  <option value="office_supplies">Office/Janitorial Supplies</option>
                  <option value="notarial_photocopy">Notarial Fee/Photocopy</option>
                  <option value="representation">Representation</option>
                  <option value="miscellaneous">Miscellaneous</option>
                </select>
                <i class="bi bi-chevron-down absolute right-3 top-1/2 transform -translate-y-1/2 text-gray-400 pointer-events-none"></i>
              </div>
            </div>
          </div>
          
          <!-- Description -->
          <div class="space-y-2 mb-6">
            <label for="description" class="block text-sm font-semibold text-gray-700">
              <i class="bi bi-file-text mr-1 text-green-600"></i>
              Description <span class="text-red-500">*</span>
            </label>
            <input 
              type="text" 
              id="description" 
              name="description" 
              class="w-full px-4 py-3 border border-gray-300 rounded-lg shadow-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-all duration-200 text-sm font-medium" 
              placeholder="Enter expense description" 
              required
            >
          </div>
          
          <!-- Second Row: Amount and Vendor -->
          <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
            <!-- Amount -->
            <div class="space-y-2">
              <label for="amount" class="block text-sm font-semibold text-gray-700">
                <i class="bi bi-cash-stack mr-1 text-emerald-600"></i>
                Amount <span class="text-red-500">*</span>
              </label>
              <input 
                type="number" 
                id="amount" 
                name="amount" 
                step="0.01" 
                min="0" 
                class="w-full px-4 py-3 border border-gray-300 rounded-lg shadow-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-all duration-200 text-sm font-medium" 
                placeholder="0.00" 
                required
              >
            </div>
            
            <!-- Vendor -->
            <div class="space-y-2">
              <label for="vendor" class="block text-sm font-semibold text-gray-700">
                <i class="bi bi-building mr-1 text-orange-600"></i>
                Vendor
              </label>
              <input 
                type="text" 
                id="vendor" 
                name="vendor" 
                class="w-full px-4 py-3 border border-gray-300 rounded-lg shadow-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-all duration-200 text-sm font-medium" 
                placeholder="Vendor name"
              >
            </div>
          </div>
          
          <!-- Reference Number -->
          <div class="space-y-2 mb-6">
            <label for="reference_no" class="block text-sm font-semibold text-gray-700">
              <i class="bi bi-receipt mr-1 text-indigo-600"></i>
              Reference Number
            </label>
            <input 
              type="text" 
              id="reference_no" 
              name="reference_no" 
              class="w-full px-4 py-3 border border-gray-300 rounded-lg shadow-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-all duration-200 text-sm font-medium" 
              placeholder="Invoice/Receipt number"
            >
          </div>
          
          <!-- Notes -->
          <div class="space-y-2">
            <label for="notes" class="block text-sm font-semibold text-gray-700">
              <i class="bi bi-sticky mr-1 text-pink-600"></i>
              Notes
            </label>
            <textarea 
              id="notes" 
              name="notes" 
              rows="3" 
              class="w-full px-4 py-3 border border-gray-300 rounded-lg shadow-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-all duration-200 text-sm font-medium resize-none" 
              placeholder="Additional notes..."
            ></textarea>
          </div>
        </div>
        
        <!-- Modal Footer -->
        <div class="modal-footer bg-gray-50 px-6 py-4 rounded-b-xl flex justify-end space-x-3">
          <button 
            type="button" 
            class="px-6 py-2.5 text-sm font-semibold text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-gray-500 focus:ring-offset-2 transition-all duration-200" 
            data-bs-dismiss="modal"
          >
            Cancel
          </button>
          <button 
            type="submit" 
            class="px-6 py-2.5 text-sm font-semibold text-white bg-gradient-to-r from-blue-600 to-blue-700 rounded-lg hover:from-blue-700 hover:to-blue-800 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 transition-all duration-200 shadow-lg hover:shadow-xl"
          >
            <i class="bi bi-plus-circle mr-1"></i>
            Add Expense
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
function deleteExpense(expenseId) {
    if (confirm('Are you sure you want to delete this expense?')) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.innerHTML = `
            <input type="hidden" name="action" value="delete_expense">
            <input type="hidden" name="expense_id" value="${expenseId}">
        `;
        document.body.appendChild(form);
        form.submit();
    }
}
</script>

<?php include __DIR__ . '/../app/views/footer.php'; ?>
