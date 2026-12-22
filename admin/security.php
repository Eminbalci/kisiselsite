<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

require_login();

$settings = get_settings($pdo);
$success_message = '';
$error_message = '';
$admin_ip = get_client_ip();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $error_message = 'Güvenlik doğrulaması başarısız (CSRF).';
    } elseif ($action === 'block_ip') {
        $ip_to_block = trim((string)($_POST['ip_address'] ?? ''));
        $reason = trim((string)($_POST['reason'] ?? 'Manuel engelleme'));
        $hours = (int)($_POST['duration_hours'] ?? 0);

        if (!filter_var($ip_to_block, FILTER_VALIDATE_IP)) {
            $error_message = 'Geçersiz IP adresi formatı.';
        } elseif ($ip_to_block === '127.0.0.1' || $ip_to_block === '::1' || $ip_to_block === $admin_ip) {
            $error_message = 'Localhost veya kendi aktif IP adresinizi engelleyemezsiniz.';
        } else {
            try {
                $expires = $hours > 0 ? date('Y-m-d H:i:s', time() + ($hours * 3600)) : null;
                $stmt = $pdo->prepare("INSERT INTO blocked_ips (ip_address, reason, blocked_by, expires_at, created_at) VALUES (:ip, :reason, :by, :exp, :now)");
                $stmt->execute([
                    'ip' => $ip_to_block,
                    'reason' => mb_substr($reason, 0, 250),
                    'by' => (string)($_SESSION['admin_username'] ?? 'admin'),
                    'exp' => $expires,
                    'now' => date('Y-m-d H:i:s'),
                ]);
                log_security_event($pdo, 'ip_blocked', 'medium', "Blocked IP {$ip_to_block} ({$reason})", $admin_ip);
                $success_message = 'IP adresi engellendi: ' . $ip_to_block;
            } catch (Throwable $e) {
                error_log('Block IP error: ' . $e->getMessage());
                $error_message = 'Bu IP adresi zaten engellenmiş olabilir.';
            }
        }
    } elseif ($action === 'unblock_ip') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $stmt = $pdo->prepare("DELETE FROM blocked_ips WHERE id = :id");
            $stmt->execute(['id' => $id]);
            $success_message = 'IP engeli kaldırıldı.';
        }
    } elseif ($action === 'clear_logs') {
        try {
            $pdo->exec("DELETE FROM security_logs");
            $success_message = 'Güvenlik günlükleri temizlendi.';
        } catch (Throwable $e) {
            error_log('Clear security logs error: ' . $e->getMessage());
            $error_message = 'Günlükler temizlenemedi.';
        }
    }
}

$health_checks = get_security_health_checks($pdo, $settings);
$passed_count = count(array_filter($health_checks, static fn(array $c): bool => $c['ok']));
$total_checks = count($health_checks);

$blocked_ips = [];
$security_logs = [];
$login_attempts = [];
try {
    $blocked_ips = $pdo->query("SELECT * FROM blocked_ips ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
    $security_logs = $pdo->query("SELECT * FROM security_logs ORDER BY id DESC LIMIT 60")->fetchAll(PDO::FETCH_ASSOC);
    $login_attempts = $pdo->query("SELECT * FROM login_attempts ORDER BY id DESC LIMIT 20")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log('Security dashboard fetch error: ' . $e->getMessage());
}

$token = generate_csrf_token();
$admin_page_title = 'Güvenlik Merkezi';
$active_page = 'security';
require __DIR__ . '/partials/header.php';
?>
<h2>Güvenlik Merkezi & WAF</h2>
<p class="main-subtitle">Güvenlik duvarı olaylarını, IP engel listesini ve sistem sağlık kontrollerini izleyin.</p>

<?php require __DIR__ . '/partials/alerts.php'; ?>

<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-card-top"><span class="stat-label">Güvenlik Skoru</span><?php echo admin_icon('shield', 'btn-svg'); ?></div>
        <div class="stat-value"><?php echo $passed_count; ?>/<?php echo $total_checks; ?></div>
        <div class="stat-hint">Aktif koruma kontrolü</div>
    </div>
    <div class="stat-card">
        <div class="stat-card-top"><span class="stat-label">Engelli IP</span><?php echo admin_icon('alert', 'btn-svg'); ?></div>
        <div class="stat-value"><?php echo count($blocked_ips); ?></div>
        <div class="stat-hint">Aktif engel kuralı</div>
    </div>
    <div class="stat-card">
        <div class="stat-card-top"><span class="stat-label">WAF / Olay Kaydı</span><?php echo admin_icon('eye', 'btn-svg'); ?></div>
        <div class="stat-value"><?php echo count($security_logs); ?></div>
        <div class="stat-hint">Son 60 olay</div>
    </div>
    <div class="stat-card">
        <div class="stat-card-top"><span class="stat-label">Aktif IP Adresiniz</span><?php echo admin_icon('globe', 'btn-svg'); ?></div>
        <div class="stat-value" style="font-family:var(--font-mono);font-size:1.15rem;margin-top:10px;"><?php echo escape($admin_ip); ?></div>
        <div class="stat-hint">Otomatik koruma dışı</div>
    </div>
</div>

<div class="grid grid-2">
    <div class="card">
        <h3>Sistem Güvenlik Kontrolleri</h3>
        <div class="check-list">
            <?php foreach ($health_checks as $hc): ?>
                <div class="check-row">
                    <div>
                        <div style="font-weight:600;font-size:0.9rem;color:var(--text-primary);"><?php echo escape($hc['label']); ?></div>
                        <div style="font-size:0.8rem;color:var(--text-muted);"><?php echo escape($hc['detail']); ?></div>
                    </div>
                    <span class="badge <?php echo $hc['ok'] ? 'badge-success' : 'badge-warning'; ?>">
                        <?php echo $hc['ok'] ? 'Aktif' : 'Kontrol Et'; ?>
                    </span>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="flex-column gap-1">
        <div class="card">
            <h3>IP Adresi Engelle</h3>
            <form action="security.php" method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo escape($token); ?>">
                <input type="hidden" name="action" value="block_ip">
                <div class="form-group">
                    <label for="ip_address">IP Adresi</label>
                    <input type="text" id="ip_address" name="ip_address" placeholder="örn: 203.0.113.45" required>
                </div>
                <div class="form-group">
                    <label for="reason">Engelleme Nedeni</label>
                    <input type="text" id="reason" name="reason" placeholder="Spam / Tarama saldırısı">
                </div>
                <div class="form-group">
                    <label for="duration_hours">Süre</label>
                    <select id="duration_hours" name="duration_hours">
                        <option value="24">24 Saat</option>
                        <option value="168">7 Gün</option>
                        <option value="720">30 Gün</option>
                        <option value="0">Kalıcı</option>
                    </select>
                </div>
                <button type="submit" class="btn btn-danger btn-block">IP Engelle</button>
            </form>
        </div>

        <div class="card">
            <h3>Engelli IP Listesi</h3>
            <?php if (count($blocked_ips) === 0): ?>
                <p class="empty-text">Engellenmiş IP adresi bulunmuyor.</p>
            <?php else: ?>
                <div class="mini-list">
                    <?php foreach ($blocked_ips as $b): ?>
                        <div class="mini-list-item">
                            <div>
                                <strong style="font-family:var(--font-mono);"><?php echo escape((string)$b['ip_address']); ?></strong>
                                <div style="font-size:0.76rem;color:var(--text-muted);"><?php echo escape((string)($b['reason'] ?? '')); ?><?php echo !empty($b['expires_at']) ? ' • Bitiş: ' . escape((string)$b['expires_at']) : ' • Kalıcı'; ?></div>
                            </div>
                            <form action="security.php" method="POST">
                                <input type="hidden" name="csrf_token" value="<?php echo escape($token); ?>">
                                <input type="hidden" name="action" value="unblock_ip">
                                <input type="hidden" name="id" value="<?php echo (int)$b['id']; ?>">
                                <button type="submit" class="btn btn-xs btn-secondary">Kaldır</button>
                            </form>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="card mt-1">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:14px;flex-wrap:wrap;">
        <h3 style="margin:0;border:none;padding:0;">Güvenlik Olay Günlüğü</h3>
        <?php if (count($security_logs) > 0): ?>
            <form action="security.php" method="POST" onsubmit="return confirm('Tüm güvenlik günlüklerini temizlemek istediğinize emin misiniz?');">
                <input type="hidden" name="csrf_token" value="<?php echo escape($token); ?>">
                <input type="hidden" name="action" value="clear_logs">
                <button type="submit" class="btn btn-xs btn-danger-outline">Günlüğü Temizle</button>
            </form>
        <?php endif; ?>
    </div>
    <div class="table-responsive">
        <table class="admin-table">
            <thead>
                <tr>
                    <th>Tarih</th>
                    <th>Tür</th>
                    <th>Önem</th>
                    <th>IP</th>
                    <th>URI</th>
                    <th>Detay</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($security_logs) === 0): ?>
                    <tr><td colspan="6" class="empty-text">Henüz güvenlik olayı kaydedilmemiş.</td></tr>
                <?php else: ?>
                    <?php foreach ($security_logs as $ev): ?>
                        <?php
                        $sev = (string)$ev['severity'];
                        $scls = ($sev === 'high' || $sev === 'critical') ? 'badge-danger' : ($sev === 'medium' ? 'badge-warning' : 'badge-muted');
                        ?>
                        <tr>
                            <td style="white-space:nowrap;font-family:var(--font-mono);font-size:0.78rem;"><?php echo escape(date('d.m.Y H:i', strtotime((string)$ev['created_at']))); ?></td>
                            <td><span class="badge badge-muted"><?php echo escape((string)$ev['event_type']); ?></span></td>
                            <td><span class="badge <?php echo $scls; ?>"><?php echo escape($sev); ?></span></td>
                            <td style="font-family:var(--font-mono);font-size:0.8rem;"><?php echo escape((string)$ev['ip_address']); ?></td>
                            <td style="font-family:var(--font-mono);font-size:0.76rem;max-width:200px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"><?php echo escape((string)($ev['request_uri'] ?? '')); ?></td>
                            <td style="font-size:0.82rem;color:var(--text-secondary);"><?php echo escape((string)($ev['details'] ?? '')); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card mt-1">
    <h3>Son Admin Giriş Denemeleri</h3>
    <div class="table-responsive">
        <table class="admin-table">
            <thead>
                <tr>
                    <th>Tarih</th>
                    <th>IP Adresi</th>
                    <th>Kullanıcı</th>
                    <th>Sonuç</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($login_attempts) === 0): ?>
                    <tr><td colspan="4" class="empty-text">Giriş denemesi kaydı yok.</td></tr>
                <?php else: ?>
                    <?php foreach ($login_attempts as $la): ?>
                        <tr>
                            <td style="font-family:var(--font-mono);font-size:0.78rem;"><?php echo escape(date('d.m.Y H:i', strtotime((string)$la['attempt_time']))); ?></td>
                            <td style="font-family:var(--font-mono);font-size:0.8rem;"><?php echo escape((string)$la['ip_address']); ?></td>
                            <td><?php echo escape((string)($la['username'] ?? '-')); ?></td>
                            <td>
                                <span class="badge <?php echo (int)$la['is_successful'] === 1 ? 'badge-success' : 'badge-danger'; ?>">
                                    <?php echo (int)$la['is_successful'] === 1 ? 'Başarılı' : 'Başarısız'; ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
