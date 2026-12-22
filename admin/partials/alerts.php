<?php
declare(strict_types=1);

if (basename($_SERVER['PHP_SELF'] ?? '') === basename(__FILE__)) {
    http_response_code(404);
    exit();
}
?>
<?php if (!empty($success_message)): ?>
    <div class="alert alert-success"><?php echo escape((string)$success_message); ?></div>
<?php endif; ?>

<?php if (!empty($error_message)): ?>
    <div class="alert alert-error"><?php echo escape((string)$error_message); ?></div>
<?php endif; ?>

<?php if (isset($_SESSION['db_fallback_warning'])): ?>
    <div class="alert alert-warning"><?php echo escape((string)$_SESSION['db_fallback_warning']); ?></div>
    <?php unset($_SESSION['db_fallback_warning']); ?>
<?php endif; ?>
