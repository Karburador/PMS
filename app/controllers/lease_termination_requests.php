<?php
/**
 * eLease - Lease Termination Requests
 * Admin page for managing lease termination requests
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';

// Require admin access
requireAdmin();

$pageTitle = 'Lease Termination Requests';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
 if (isset($_POST['action'])) {
 switch ($_POST['action']) {
 case 'approve':
 $id = $_POST['id'] ?? 0;
 $admin_notes = trim($_POST['admin_notes'] ?? '');
 
 try {
 $db = Database::getInstance();
 
 // Get request details
 $stmt = $db->prepare("
 SELECT ltr.*, l.unit_id, u.unit_code, t.user_id as tenant_user_id, usr.name as tenant_name
 FROM lease_termination_requests ltr
 JOIN leases l ON ltr.lease_id = l.id
 JOIN units u ON l.unit_id = u.id
 JOIN tenants t ON ltr.tenant_id = t.id
 JOIN users usr ON t.user_id = usr.id
 WHERE ltr.id = ?
 ");
 $stmt->execute([$id]);
 $request = $stmt->fetch();
 
 if (!$request) {
 setFlashMessage('error', 'Termination request not found.');
 break;
 }
 
 if ($request['status'] !== 'pending') {
 setFlashMessage('error', 'This request has already been processed.');
 break;
 }
 
 $db->getConnection()->beginTransaction();
 
 // Update request status
 $stmt = $db->prepare("
 UPDATE lease_termination_requests 
 SET status = 'approved', admin_notes = ?, processed_at = NOW()
 WHERE id = ?
 ");
 $stmt->execute([$admin_notes, $id]);
 
 // End the lease
 $stmt = $db->prepare("UPDATE leases SET status = 'ended' WHERE id = ?");
 $stmt->execute([$request['lease_id']]);
 
 // Update unit status to available
 $stmt = $db->prepare("UPDATE units SET status = 'available' WHERE id = ?");
 $stmt->execute([$request['unit_id']]);
 
 // Create notification for tenant
 $stmt = $db->prepare("
 INSERT INTO notifications (user_id, title, body, created_at)
 VALUES (?, 'Lease Termination Approved', ?, NOW())
 ");
 $stmt->execute([
 $request['tenant_user_id'], 
 "Your lease termination request has been approved. Your lease for unit {$request['unit_code']} has been ended."
 ]);
 
 $db->getConnection()->commit();
 
 logAction($_SESSION['user_id'], 'approve', 'lease_termination_requests', $id, "Approved termination request for tenant: {$request['tenant_name']}");
 setFlashMessage('success', 'Lease termination request approved successfully.');
 
 } catch (Exception $e) {
 if ($db->getConnection()->inTransaction()) {
 $db->getConnection()->rollBack();
 }
 setFlashMessage('error', 'Failed to approve termination request: ' . $e->getMessage());
 }
 break;
 
 case 'reject':
 $id = $_POST['id'] ?? 0;
 $admin_notes = trim($_POST['admin_notes'] ?? '');
 
 try {
 $db = Database::getInstance();
 
 // Get request details
 $stmt = $db->prepare("
 SELECT ltr.*, t.user_id as tenant_user_id, usr.name as tenant_name
 FROM lease_termination_requests ltr
 JOIN tenants t ON ltr.tenant_id = t.id
 JOIN users usr ON t.user_id = usr.id
 WHERE ltr.id = ?
 ");
 $stmt->execute([$id]);
 $request = $stmt->fetch();
 
 if (!$request) {
 setFlashMessage('error', 'Termination request not found.');
 break;
 }
 
 if ($request['status'] !== 'pending') {
 setFlashMessage('error', 'This request has already been processed.');
 break;
 }
 
 // Update request status
 $stmt = $db->prepare("
 UPDATE lease_termination_requests 
 SET status = 'rejected', admin_notes = ?, processed_at = NOW()
 WHERE id = ?
 ");
 $stmt->execute([$admin_notes, $id]);
 
 // Create notification for tenant
 $stmt = $db->prepare("
 INSERT INTO notifications (user_id, title, body, created_at)
 VALUES (?, 'Lease Termination Rejected', ?, NOW())
 ");
 $stmt->execute([
 $request['tenant_user_id'], 
 "Your lease termination request has been rejected. Reason: $admin_notes"
 ]);
 
 logAction($_SESSION['user_id'], 'reject', 'lease_termination_requests', $id, "Rejected termination request for tenant: {$request['tenant_name']}");
 setFlashMessage('success', 'Lease termination request rejected successfully.');
 
 } catch (Exception $e) {
 setFlashMessage('error', 'Failed to reject termination request: ' . $e->getMessage());
 }
 break;
 }
 
 header('Location: lease_termination_requests.php');
 exit;
 }
}

// Get termination requests with search and pagination
$search = $_GET['search'] ?? '';
$status = $_GET['status'] ?? '';
$page = max(1, intval($_GET['page'] ?? 1));
$limit = 20;
$offset = ($page - 1) * $limit;

try {
 $db = Database::getInstance();
 
 // Build search query
 $whereClause = '';
 $params = [];
 
 if (!empty($search)) {
 $whereClause = "WHERE usr.name LIKE ? OR u.unit_code LIKE ?";
 $searchTerm = "%$search%";
 $params = [$searchTerm, $searchTerm];
 }
 
 if (!empty($status)) {
 $whereClause = empty($whereClause) ? "WHERE ltr.status = ?" : $whereClause . " AND ltr.status = ?";
 $params[] = $status;
 }
 
 // Get total count
 $countSql = "
 SELECT COUNT(*) as total 
 FROM lease_termination_requests ltr
 JOIN tenants t ON ltr.tenant_id = t.id
 JOIN users usr ON t.user_id = usr.id
 JOIN leases l ON ltr.lease_id = l.id
 JOIN units u ON l.unit_id = u.id
 $whereClause
 ";
 $stmt = $db->prepare($countSql);
 $stmt->execute($params);
 $totalRequests = $stmt->fetch()['total'];
 
 $totalPages = ceil($totalRequests / $limit);
 
 // Get requests
 $sql = "
 SELECT ltr.*, 
 usr.name as tenant_name,
 usr.email as tenant_email,
 u.unit_code,
 l.rent_amount,
 l.start_date,
 l.end_date
 FROM lease_termination_requests ltr
 JOIN tenants t ON ltr.tenant_id = t.id
 JOIN users usr ON t.user_id = usr.id
 JOIN leases l ON ltr.lease_id = l.id
 JOIN units u ON l.unit_id = u.id
 $whereClause
 ORDER BY ltr.requested_at DESC
 LIMIT ? OFFSET ?
 ";
 
 $stmt = $db->prepare($sql);
 $stmt->execute(array_merge($params, [$limit, $offset]));
 $requests = $stmt->fetchAll();
 
} catch (Exception $e) {
 $error = 'Failed to load termination requests: ' . $e->getMessage();
 $requests = [];
 $totalRequests = 0;
 $totalPages = 1;
}

include __DIR__ . '/../views/header.php';
?>
<div class="flex h-screen bg-gray-50">
    <?php include __DIR__ . '/../views/sidebar.php'; ?>
    
    <main class="flex-1 overflow-x-hidden overflow-y-auto bg-gray-50">
        <div class="container mx-auto px-6 py-8">
            <!-- Page Header -->
            <div class="mb-6">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h1 class="text-2xl font-bold text-gray-900 flex items-center">
                            <i class="bi bi-file-earmark-text mr-3 text-primary-600"></i>
                            Lease Termination Requests
                        </h1>
                        <p class="mt-1 text-sm text-gray-600">Manage tenant lease termination requests and approvals</p>
                    </div>
                    <div class="mt-2 sm:mt-0">
                        <button type="button" onclick="location.reload()" class="inline-flex items-center px-3 py-1.5 border border-gray-300 rounded-md shadow-sm text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                            <i class="bi bi-arrow-clockwise mr-1"></i>
                            Refresh Data
                        </button>
                    </div>
                </div>
            </div>

            <!-- Flash Messages -->
            <div class="mb-4">
                <?php displayFlashMessage(); ?>
            </div>

            <!-- Search and Filters -->
            <div class="bg-white shadow-sm rounded-lg border border-gray-200 mb-6">
                <!-- Header -->
                <div class="bg-gray-50 px-6 py-4 border-b border-gray-200">
                    <div class="flex items-center">
                        <div class="flex-shrink-0">
                            <i class="bi bi-search text-primary-600 text-lg"></i>
                        </div>
                        <div class="ml-3">
                            <h3 class="text-lg font-medium text-gray-900">Search & Filters</h3>
                            <p class="text-sm text-gray-600">Find termination requests by tenant, unit, or status</p>
                        </div>
                    </div>
                </div>

                <!-- Filter Form -->
                <div class="p-6">
                    <form method="GET" class="space-y-4">
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">
                                    <i class="bi bi-search mr-1"></i>Search
                                </label>
                                <div class="relative">
                                    <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                        <i class="bi bi-search text-gray-400"></i>
                                    </div>
                                    <input type="text" name="search" 
                                           placeholder="Search by tenant name or unit code..." 
                                           value="<?php echo htmlspecialchars($search); ?>"
                                           class="block w-full pl-10 pr-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 sm:text-sm">
                                </div>
                            </div>
                            
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">
                                    <i class="bi bi-funnel mr-1"></i>Status
                                </label>
                                <select name="status" class="block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-primary-500 focus:border-primary-500 sm:text-sm">
                                    <option value="">All Statuses</option>
                                    <option value="pending" <?php echo $status === 'pending' ? 'selected' : ''; ?>>Pending</option>
                                    <option value="approved" <?php echo $status === 'approved' ? 'selected' : ''; ?>>Approved</option>
                                    <option value="rejected" <?php echo $status === 'rejected' ? 'selected' : ''; ?>>Rejected</option>
                                </select>
                            </div>
                            
                            <div class="flex items-end">
                                <button type="submit" class="w-full inline-flex items-center justify-center px-4 py-2 border border-transparent rounded-md shadow-sm text-sm font-medium text-white bg-primary-600 hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                                    <i class="bi bi-search mr-2"></i>Apply Filters
                                </button>
                            </div>
                        </div>

                        <!-- Results Summary -->
                        <?php if (!empty($search) || !empty($status)): ?>
                        <div class="bg-blue-50 border border-blue-200 rounded-md p-4">
                            <div class="flex items-center justify-between">
                                <div class="text-sm text-blue-800">
 Showing <?php echo $offset + 1; ?> - <?php echo min($offset + $limit, $totalRequests); ?> 
 of <?php echo $totalRequests; ?> requests
 <?php if (!empty($search)): ?>
 matching "<?php echo htmlspecialchars($search); ?>"
 <?php endif; ?><?php if (!empty($status)): ?>
 with <?php echo $status; ?> status
 <?php endif; ?></div><a href="lease_termination_requests.php" ><i></i>Clear All Filters
 </a></div></div><?php endif; ?></form></div></div></div><!-- Requests List --><div><?php if (empty($requests)): ?><div><div><div><i></i></div><h4 ><?php echo (!empty($search) || !empty($status)) ? 'No requests found matching your criteria.' : 'No Termination Requests'; ?></h4><?php if (empty($search) && empty($status)): ?><p>No tenants have submitted lease termination requests yet.</p><?php else: ?><p>Try adjusting your search criteria or filters.</p><a href="lease_termination_requests.php" ><i></i>Clear Filters
 </a><?php endif; ?></div></div><?php else: ?><div><div><div><div><h3><i></i>Termination Requests
 </h3></div></div></div><div><table ><thead ><tr><th scope="col" >Tenant & Unit</th><th scope="col" >Request Details</th><th scope="col" >Lease Information</th><th scope="col" >Status</th><th scope="col" >Actions</th></tr></thead><tbody><?php foreach ($requests as $request): ?><tr ><td ><div><div><?php echo htmlspecialchars($request['tenant_name']); ?></div><div><i></i><?php echo htmlspecialchars($request['unit_code']); ?></div><?php if ($request['tenant_email']): ?><div><i></i><?php echo htmlspecialchars($request['tenant_email']); ?></div><?php endif; ?></div></td><td ><div><div><span>Requested:</span><span><?php echo formatDate($request['requested_at']); ?></span></div><?php if ($request['preferred_end_date']): ?><div><span>Preferred End:</span><span><?php echo formatDate($request['preferred_end_date']); ?></span></div><?php endif; ?><div><span>Reason:</span><span><?php echo htmlspecialchars(truncate($request['reason'], 50)); ?></span></div></div></td><td ><div><div><span>Start:</span><span><?php echo formatDate($request['start_date']); ?></span></div><div><span>End:</span><span><?php echo formatDate($request['end_date']); ?></span></div><div><span>Rent:</span><span><?php echo formatCurrency($request['rent_amount']); ?></span></div></div></td><td ><?php 
 $statusClass = '';
 $statusText = '';
 switch ($request['status']) {
 case 'pending':
 $statusClass = 'bg-yellow-100 text-yellow-800';
 $statusText = 'Pending';
 break;
 case 'approved':
 $statusClass = 'bg-green-100 text-green-800';
 $statusText = 'Approved';
 break;
 case 'rejected':
 $statusClass = 'bg-red-100 text-red-800';
 $statusText = 'Rejected';
 break;
 default:
 $statusClass = 'bg-gray-100 text-gray-800';
 $statusText = ucfirst($request['status']);
 }
 ?><span><?php echo $statusText; ?></span></td><td ><div><button type="button" 
 onclick="viewRequest(<?php echo htmlspecialchars(json_encode($request)); ?>)"
 title="View Details"><i></i>View
 </button><?php if ($request['status'] === 'pending'): ?><button type="button" 
 onclick="processRequest(<?php echo $request['id']; ?>, 'approve')"
 title="Approve"><i></i>Approve
 </button><button type="button" 
 onclick="processRequest(<?php echo $request['id']; ?>, 'reject')"
 title="Reject"><i></i>Reject
 </button><?php endif; ?></div></td></tr><?php endforeach; ?></tbody></table></div><!-- Pagination --><?php if ($totalPages > 1): ?><div><nav aria-label="Requests pagination"><div><div>
 Showing page <?php echo $page; ?> of <?php echo $totalPages; ?></div><div><?php if ($page > 1): ?><a href="?page=<?php echo $page - 1; ?><?php echo !empty($search) ? '&search=' . urlencode($search) : ''; ?><?php echo !empty($status) ? '&status=' . urlencode($status) : ''; ?>" 
 ><i></i> Previous
 </a><?php endif; ?><?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?><a href="?page=<?php echo $i; ?><?php echo !empty($search) ? '&search=' . urlencode($search) : ''; ?><?php echo !empty($status) ? '&status=' . urlencode($status) : ''; ?>" 
 ><?php echo $i; ?></a><?php endfor; ?><?php if ($page < $totalPages): ?><a href="?page=<?php echo $page + 1; ?><?php echo !empty($search) ? '&search=' . urlencode($search) : ''; ?><?php echo !empty($status) ? '&status=' . urlencode($status) : ''; ?>" 
 >
 Next <i></i></a><?php endif; ?></div></div></nav></div><?php endif; ?></div></div><?php endif; ?></div></main></div><!-- View Request Modal --><div class="modal fade" id="viewRequestModal" tabindex="-1"><div class="modal-dialog modal-lg"><div class="modal-content"><div class="modal-header"><h5 class="modal-title">Termination Request Details</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body" id="requestDetails"><!-- Content will be loaded here --></div><div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button></div></div></div></div><!-- Process Request Modal --><div class="modal fade" id="processRequestModal" tabindex="-1"><div class="modal-dialog"><div class="modal-content"><form method="POST"><input type="hidden" name="action" id="process_action"><input type="hidden" name="id" id="process_request_id"><?php echo getCsrfTokenField(); ?><div class="modal-header"><h5 class="modal-title" id="processModalTitle">Process Request</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><div><label for="admin_notes" class="form-label">Admin Notes *</label><textarea class="form-control" id="admin_notes" name="admin_notes" rows="3" required></textarea><small >Please provide notes explaining your decision.</small></div></div><div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn" id="processSubmitButton">Process Request</button></div></form></div></div></div><script>
function viewRequest(request) {
 const content = `
 <div class="row"><div class="col-md-6"><h6>Request Information</h6><p><strong>ID:</strong> #${request.id}</p><p><strong>Requested:</strong> ${new Date(request.requested_at).toLocaleDateString()}</p><p><strong>Status:</strong> ${request.status}</p>
 ${request.preferred_end_date ? `<p><strong>Preferred End Date:</strong> ${new Date(request.preferred_end_date).toLocaleDateString()}</p>` : ''}
 ${request.processed_at ? `<p><strong>Processed:</strong> ${new Date(request.processed_at).toLocaleDateString()}</p>` : ''}
 </div><div class="col-md-6"><h6>Tenant & Unit</h6><p><strong>Tenant:</strong> ${request.tenant_name}</p><p><strong>Unit:</strong> ${request.unit_code}</p><p><strong>Email:</strong> ${request.tenant_email}</p></div></div><hr><h6>Reason for Termination</h6><p>${request.reason}</p>
 ${request.admin_notes ? `<hr><h6>Admin Notes</h6><p>${request.admin_notes}</p>` : ''}
 `;
 
 document.getElementById('requestDetails').innerHTML = content;
 new bootstrap.Modal(document.getElementById('viewRequestModal')).show();
}

function processRequest(id, action) {
 document.getElementById('process_request_id').value = id;
 document.getElementById('process_action').value = action;
 
 const modal = document.getElementById('processRequestModal');
 const title = document.getElementById('processModalTitle');
 const button = document.getElementById('processSubmitButton');
 
 if (action === 'approve') {
 title.textContent = 'Approve Termination Request';
 button.textContent = 'Approve Request';
 button.className = 'btn btn-success';
 } else {
 title.textContent = 'Reject Termination Request';
 button.textContent = 'Reject Request';
 button.className = 'btn btn-danger';
 }
 
 new bootstrap.Modal(modal).show();
}
</script><style>
.card {
 border: none;
 box-shadow: 0 0.15rem 1.75rem 0 rgba(58, 59, 69, 0.15) !important;
}

.card-header {
 color: white !important;
 background: linear-gradient(135deg, #4e73df 0%, #2e59d9 100%) !important;
}

.card-header h6 {
 color: white !important;
}

.table th {
 background-color: #f8f9fc;
 border-top: none;
 font-weight: 600;
 color: #5a5c69;
}

.badge {
 font-size: 0.75rem;
 font-weight: 600;
 padding: 0.5em 0.75em;
}
</style><?php include __DIR__ . '/../views/footer.php'; ?>