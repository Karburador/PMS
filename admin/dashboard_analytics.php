<?php
/**
 * Dashboard Analytics - Detailed Charts Page
 * Lightweight charts using CSS and SVG only
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/helpers/functions.php';

requireAdmin();

$pageTitle = 'Dashboard Analytics';

try {
    $db = Database::getInstance();
    
    // Get data for charts
    $monthlyData = [];
    for ($i = 11; $i >= 0; $i--) {
        $month = date('Y-m', strtotime("-$i months"));
        $stmt = $db->prepare("
            SELECT COALESCE(SUM(amount), 0) AS total
            FROM payments
            WHERE DATE_FORMAT(paid_at, '%Y-%m') = ?
        ");
        $stmt->execute([$month]);
        $monthlyData[] = [
            'month' => date('M Y', strtotime("-$i months")),
            'amount' => (float)$stmt->fetch()['total']
        ];
    }
    
    // Property performance data
    $propertyData = $db->fetchAll("
        SELECT 
            p.name as property_name,
            COUNT(u.id) as total_units,
            COUNT(CASE WHEN u.status = 'occupied' THEN 1 END) as occupied_units,
            ROUND(COUNT(CASE WHEN u.status = 'occupied' THEN 1 END) * 100.0 / COUNT(u.id), 1) as occupancy_rate
        FROM properties p
        LEFT JOIN units u ON p.id = u.property_id
        GROUP BY p.id, p.name
        HAVING COUNT(u.id) > 0
        ORDER BY occupancy_rate DESC
    ");
    
} catch (Exception $e) {
    $error = 'Failed to load analytics data: ' . $e->getMessage();
    $monthlyData = [];
    $propertyData = [];
}

include __DIR__ . '/../app/views/header.php';
?>

<!-- Analytics Header -->
<div class="mb-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">Dashboard Analytics</h1>
            <p class="mt-1 text-sm text-gray-600">Detailed visual analytics and performance metrics</p>
        </div>
        <div class="mt-2 sm:mt-0">
            <a href="admin_dashboard.php" class="inline-flex items-center px-3 py-1.5 border border-gray-300 rounded-md shadow-sm text-xs font-medium text-gray-700 bg-white hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                <i class="bi bi-arrow-left mr-1"></i>
                Back to Dashboard
            </a>
        </div>
    </div>
</div>

<?php if (!empty($error)): ?>
    <div class="mb-3 bg-red-50 border border-red-200 rounded-md p-3">
        <div class="flex">
            <div class="flex-shrink-0">
                <i class="bi bi-exclamation-triangle text-red-400"></i>
            </div>
            <div class="ml-2">
                <p class="text-xs text-red-800"><?php echo htmlspecialchars($error); ?></p>
            </div>
        </div>
    </div>
<?php endif; ?>

<!-- Collections Trend Chart (CSS-Only) -->
<div class="bg-white rounded-xl shadow-lg border border-gray-200 mb-6">
    <div class="px-6 py-4 border-b border-gray-200">
        <div class="flex items-center">
            <div class="w-8 h-8 bg-gradient-to-r from-blue-500 to-blue-600 rounded-lg flex items-center justify-center mr-3">
                <i class="bi bi-graph-up text-white text-sm"></i>
            </div>
            <h3 class="text-lg font-semibold text-gray-900">Monthly Collections Trend</h3>
        </div>
    </div>
    <div class="p-6">
        <!-- CSS-Only Bar Chart -->
        <div class="space-y-4">
            <?php 
            $maxAmount = max(array_column($monthlyData, 'amount'));
            foreach ($monthlyData as $data): 
                $percentage = $maxAmount > 0 ? ($data['amount'] / $maxAmount) * 100 : 0;
            ?>
            <div class="flex items-center justify-between">
                <span class="text-sm text-gray-600 w-16"><?php echo $data['month']; ?></span>
                <div class="flex items-center flex-1 mx-4">
                    <div class="w-full bg-gray-200 rounded-full h-4 mr-3 relative overflow-hidden">
                        <div class="bg-gradient-to-r from-blue-500 to-blue-600 h-4 rounded-full transition-all duration-1000 ease-out chart-bar" 
                             style="width: <?php echo $percentage; ?>%">
                            <div class="absolute inset-0 bg-gradient-to-r from-transparent to-white opacity-30"></div>
                        </div>
                    </div>
                    <span class="text-sm font-medium text-gray-900 w-20 text-right">₱<?php echo number_format($data['amount'], 0); ?></span>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<!-- Property Performance Chart (SVG) -->
<div class="bg-white rounded-xl shadow-lg border border-gray-200 mb-6">
    <div class="px-6 py-4 border-b border-gray-200">
        <div class="flex items-center">
            <div class="w-8 h-8 bg-gradient-to-r from-green-500 to-green-600 rounded-lg flex items-center justify-center mr-3">
                <i class="bi bi-building text-white text-sm"></i>
            </div>
            <h3 class="text-lg font-semibold text-gray-900">Property Performance</h3>
        </div>
    </div>
    <div class="p-6">
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <!-- Property List -->
            <div class="space-y-4">
                <?php foreach ($propertyData as $property): ?>
                <div class="flex items-center justify-between p-4 bg-gray-50 rounded-lg">
                    <div class="flex-1">
                        <h4 class="text-sm font-semibold text-gray-900"><?php echo htmlspecialchars($property['property_name']); ?></h4>
                        <p class="text-xs text-gray-600"><?php echo $property['occupied_units']; ?> of <?php echo $property['total_units']; ?> units</p>
                    </div>
                    <div class="flex items-center">
                        <div class="w-16 bg-gray-200 rounded-full h-2 mr-3">
                            <div class="bg-green-500 h-2 rounded-full transition-all duration-1000 ease-out" 
                                 style="width: <?php echo $property['occupancy_rate']; ?>%"></div>
                        </div>
                        <span class="text-sm font-bold text-gray-900"><?php echo $property['occupancy_rate']; ?>%</span>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            
            <!-- SVG Radial Chart -->
            <div class="flex items-center justify-center">
                <svg class="w-48 h-48" viewBox="0 0 200 200">
                    <?php 
                    $totalProperties = count($propertyData);
                    $anglePerProperty = 360 / $totalProperties;
                    $currentAngle = 0;
                    $colors = ['#3b82f6', '#10b981', '#f59e0b', '#ef4444', '#8b5cf6', '#06b6d4'];
                    ?>
                    <?php foreach ($propertyData as $index => $property): ?>
                    <?php 
                    $angle = ($property['occupancy_rate'] / 100) * $anglePerProperty;
                    $x1 = 100 + 60 * cos(deg2rad($currentAngle - 90));
                    $y1 = 100 + 60 * sin(deg2rad($currentAngle - 90));
                    $x2 = 100 + 60 * cos(deg2rad($currentAngle + $angle - 90));
                    $y2 = 100 + 60 * sin(deg2rad($currentAngle + $angle - 90));
                    $largeArc = $angle > 180 ? 1 : 0;
                    ?>
                    <path d="M 100 100 L <?php echo $x1; ?> <?php echo $y1; ?> A 60 60 0 <?php echo $largeArc; ?> 1 <?php echo $x2; ?> <?php echo $y2; ?> Z" 
                          fill="<?php echo $colors[$index % count($colors)]; ?>" 
                          class="chart-segment"
                          data-property="<?php echo htmlspecialchars($property['property_name']); ?>"
                          data-rate="<?php echo $property['occupancy_rate']; ?>"/>
                    <?php $currentAngle += $anglePerProperty; ?>
                    <?php endforeach; ?>
                    
                    <!-- Center Circle -->
                    <circle cx="100" cy="100" r="30" fill="white" stroke="#e5e7eb" stroke-width="2"/>
                    <text x="100" y="100" text-anchor="middle" dy="0.3em" class="text-lg font-bold fill-gray-900">
                        <?php echo count($propertyData); ?> Properties
                    </text>
                </svg>
            </div>
        </div>
    </div>
</div>

<!-- Interactive Metrics -->
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
    <!-- Revenue Growth -->
    <div class="bg-white rounded-xl shadow-lg border border-gray-200 p-6">
        <div class="flex items-center justify-between mb-4">
            <h4 class="text-lg font-semibold text-gray-900">Revenue Growth</h4>
            <div class="w-12 h-12 bg-green-100 rounded-xl flex items-center justify-center">
                <i class="bi bi-arrow-up text-green-600 text-xl"></i>
            </div>
        </div>
        <div class="text-3xl font-bold text-green-600 mb-2">+15.2%</div>
        <p class="text-sm text-gray-600 mb-4">Compared to last quarter</p>
        <!-- CSS-Only Sparkline -->
        <svg class="w-full h-8" viewBox="0 0 100 20">
            <polyline 
                fill="none" 
                stroke="#10b981" 
                stroke-width="2" 
                points="0,15 10,12 20,8 30,10 40,6 50,4 60,3 70,2 80,1 90,0 100,0"
                class="sparkline"
            />
        </svg>
    </div>
    
    <!-- Occupancy Trend -->
    <div class="bg-white rounded-xl shadow-lg border border-gray-200 p-6">
        <div class="flex items-center justify-between mb-4">
            <h4 class="text-lg font-semibold text-gray-900">Occupancy Trend</h4>
            <div class="w-12 h-12 bg-blue-100 rounded-xl flex items-center justify-center">
                <i class="bi bi-houses text-blue-600 text-xl"></i>
            </div>
        </div>
        <div class="text-3xl font-bold text-blue-600 mb-2">87.5%</div>
        <p class="text-sm text-gray-600 mb-4">Current occupancy rate</p>
        <!-- CSS-Only Sparkline -->
        <svg class="w-full h-8" viewBox="0 0 100 20">
            <polyline 
                fill="none" 
                stroke="#3b82f6" 
                stroke-width="2" 
                points="0,10 10,8 20,6 30,7 40,5 50,4 60,3 70,2 80,1 90,0 100,0"
                class="sparkline"
            />
        </svg>
    </div>
    
    <!-- Maintenance Efficiency -->
    <div class="bg-white rounded-xl shadow-lg border border-gray-200 p-6">
        <div class="flex items-center justify-between mb-4">
            <h4 class="text-lg font-semibold text-gray-900">Maintenance Efficiency</h4>
            <div class="w-12 h-12 bg-yellow-100 rounded-xl flex items-center justify-center">
                <i class="bi bi-tools text-yellow-600 text-xl"></i>
            </div>
        </div>
        <div class="text-3xl font-bold text-yellow-600 mb-2">92.3%</div>
        <p class="text-sm text-gray-600 mb-4">Requests resolved on time</p>
        <!-- CSS-Only Sparkline -->
        <svg class="w-full h-8" viewBox="0 0 100 20">
            <polyline 
                fill="none" 
                stroke="#f59e0b" 
                stroke-width="2" 
                points="0,15 10,12 20,10 30,8 40,6 50,5 60,4 70,3 80,2 90,1 100,0"
                class="sparkline"
            />
        </svg>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Animate chart bars
    const chartBars = document.querySelectorAll('.chart-bar');
    chartBars.forEach((bar, index) => {
        bar.style.width = '0%';
        setTimeout(() => {
            const targetWidth = bar.getAttribute('style').match(/width: ([^;]+)/)[1];
            bar.style.width = targetWidth;
        }, 500 + (index * 100));
    });

    // Animate SVG segments
    const segments = document.querySelectorAll('.chart-segment');
    segments.forEach((segment, index) => {
        segment.style.opacity = '0';
        segment.style.transform = 'scale(0)';
        segment.style.transition = 'opacity 0.5s ease-in-out, transform 0.5s ease-in-out';
        
        setTimeout(() => {
            segment.style.opacity = '1';
            segment.style.transform = 'scale(1)';
        }, 1000 + (index * 200));
    });

    // Animate sparklines
    const sparklines = document.querySelectorAll('.sparkline');
    sparklines.forEach(line => {
        const length = line.getTotalLength();
        line.style.strokeDasharray = length;
        line.style.strokeDashoffset = length;
        line.style.transition = 'stroke-dashoffset 2s ease-in-out';
        
        setTimeout(() => {
            line.style.strokeDashoffset = '0';
        }, 1500);
    });

    // Add tooltips to property segments
    segments.forEach(segment => {
        segment.addEventListener('mouseenter', function() {
            const property = this.getAttribute('data-property');
            const rate = this.getAttribute('data-rate');
            
            // Create tooltip
            const tooltip = document.createElement('div');
            tooltip.className = 'absolute bg-gray-900 text-white text-xs rounded px-2 py-1 z-50';
            tooltip.textContent = `${property}: ${rate}%`;
            tooltip.style.left = event.pageX + 'px';
            tooltip.style.top = (event.pageY - 30) + 'px';
            
            document.body.appendChild(tooltip);
            this.tooltip = tooltip;
        });
        
        segment.addEventListener('mouseleave', function() {
            if (this.tooltip) {
                document.body.removeChild(this.tooltip);
                this.tooltip = null;
            }
        });
    });
});
</script>

<?php include __DIR__ . '/../app/views/footer.php'; ?>
