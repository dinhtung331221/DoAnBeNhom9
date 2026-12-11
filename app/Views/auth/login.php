<section class="auth-card">
    <div class="auth-heading"><h1>Đăng nhập nhân viên</h1></div>
    <?php if ($message = flash('error')): ?><div class="alert alert-error"><?= e($message) ?></div><?php endif; ?>
    <form action="<?= url('login') ?>" method="post" class="form-stack">
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <label class="field"><span>Tên đăng nhập</span><input name="username" autocomplete="username" required placeholder="admin"></label>
        <label class="field"><span>Mật khẩu</span><input type="password" name="password" autocomplete="current-password" required placeholder="Tối thiểu 8 ký tự"></label>
        <button class="button button-primary button-block" type="submit">Đăng nhập <span aria-hidden="true">→</span></button>
    </form>
    <p class="auth-switch"><a href="<?= e(url('customer')) ?>">Đặt món tại bàn</a></p>
    <div class="demo-note"><strong>Tài khoản demo</strong><span>admin / Admin@123</span></div>
</section>

