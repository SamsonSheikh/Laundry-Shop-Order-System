<?php
// Small site header used across client pages. Assumes session_start() already called.
?>
<div style="background:#f8fafc;padding:12px 18px;border-bottom:1px solid #e6e9ef;margin-bottom:14px;font-family:Arial,sans-serif;">
    <div style="max-width:1100px;margin:0 auto;display:flex;justify-content:space-between;align-items:center">
        <div style="font-weight:700;color:#007bff;font-size:28px">Laundry Shop</div>
        <div>
            <?php if (!empty($_SESSION['customer_id'])): ?>
                <a href="logout.php" style="margin-right:12px;">Logout</a>
            <?php else: ?>
                <a href="../index.php" style="margin-right:12px;">Login</a>
                <a href="signup.php" style="margin-right:12px;">Sign up</a>
            <?php endif; ?>
        </div>
    </div>
</div>
