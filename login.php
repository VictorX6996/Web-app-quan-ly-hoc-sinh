<?php
// Trang đầu: đăng nhập. Không có đăng ký công khai – tài khoản do quản trị viên cấp.
require __DIR__ . '/includes/bootstrap.php';

// Đã đăng nhập thì vào thẳng trang theo vai trò
if ($u = current_user()) redirect(home_path($u['vai_tro']));

$error = null;
$username = '';

// Gửi form: kiểm tra tài khoản (khóa tạm khi sai nhiều lần); đúng thì đăng nhập, phải đổi mật khẩu tạm thì sang trang đổi mật khẩu
if (is_post()) {
    csrf_check();
    $username = (string)($_POST['username'] ?? '');
    [$acc, $error] = attempt_login($username, (string)($_POST['password'] ?? ''));
    if ($acc) {
        login_user($acc);
        redirect($acc['phai_doi_mk'] ? 'matkhau.php' : home_path($acc['vai_tro']));
    }
}
// Thông báo một lần (vd "Bạn đã đăng xuất")
$notice = flash_html();
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>Đăng nhập – <?= e(APP_NAME) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;800&family=Lora:ital,wght@0,700;1,700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(asset('assets/css/app.css')) ?>">
    <script src="<?= e(asset('assets/js/app.js')) ?>" defer></script>
</head>
<body>
<div class="lp">
    <main class="lp-box">

        <!-- Bên trái: giới thiệu và hình minh họa -->
        <section class="lp-hero">
            <span class="lp-eye">Trung tâm ngoại ngữ</span>
            <h1>Không gian học tập <em><?= e(APP_NAME) ?>.</em></h1>
            <p>Lịch học, điểm danh, bài giảng và kết quả học tập của giáo viên và học sinh ở cùng một nơi.</p>

            <svg class="lp-art" viewBox="0 0 520 300" role="img" aria-label="Minh họa lớp học trực tuyến">

                <!-- sách mở -->
                <g transform="rotate(-12 70 50)">
                    <rect x="40" y="30" width="58" height="40" rx="3" fill="#fff"/>
                    <path d="M69 30v40" stroke="#e7c6cc" stroke-width="2"/>
                    <path d="M47 42h15M47 50h15M76 42h15M76 50h15" stroke="#c44961" stroke-width="3" stroke-linecap="round"/>
                </g>

                <!-- wifi -->
                <g fill="none" stroke="#fff" stroke-width="3.5" stroke-linecap="round">
                    <path d="M244 36a24 24 0 0 1 32 0"/>
                    <path d="M250 43a14 14 0 0 1 20 0"/>
                </g>
                <circle cx="260" cy="51" r="3.5" fill="#fff"/>

                <!-- chữ ABC -->
                <text
                    x="362" y="44"
                    font-family="Be Vietnam Pro,sans-serif" font-size="22" font-weight="800"
                    fill="#f0b4bf" transform="rotate(8 380 38)"
                >ABC</text>

                <!-- quả địa cầu -->
                <circle cx="440" cy="62" r="17" fill="#5aa9e6" stroke="#fff" stroke-width="3"/>
                <path d="M432 52c6 2 4 8 9 9s3 8-2 12M446 50c-2 5 4 6 6 10" stroke="#3fb37a" stroke-width="5" fill="none" stroke-linecap="round"/>

                <!-- ngôi sao -->
                <path d="M468 118l5 11 12 1-9 8 3 12-11-6-11 6 3-12-9-8 12-1z" fill="#f7c948"/>

                <!-- laptop -->
                <rect x="148" y="78" width="232" height="158" rx="14" fill="#3a1119"/>
                <rect x="160" y="90" width="208" height="134" rx="6" fill="#fdf1f3"/>

                <!-- giáo viên trên màn hình -->
                <path d="M222 224c0-30 18-46 42-46s42 16 42 46z" fill="#c44961"/>
                <circle cx="264" cy="150" r="24" fill="#f6c7b0"/>
                <path d="M240 148c0-18 11-26 24-26s24 8 24 26c-6-9-14-12-24-12s-18 3-24 12z" fill="#3a1119"/>
                <g fill="none" stroke="#3a1119" stroke-width="2.4">
                    <circle cx="255" cy="153" r="6"/>
                    <circle cx="273" cy="153" r="6"/>
                    <path d="M261 153h6"/>
                </g>
                <path d="M257 166q7 5 14 0" stroke="#a8453b" stroke-width="2.2" fill="none" stroke-linecap="round"/>

                <!-- nhãn đang học -->
                <rect x="300" y="100" width="92" height="26" rx="13" fill="#dcf5e6"/>
                <circle cx="314" cy="113" r="4.5" fill="#1f8a4c"/>
                <text
                    x="324" y="117.5"
                    font-family="Be Vietnam Pro,sans-serif" font-size="11.5" font-weight="600"
                    fill="#14663a"
                >Đang học</text>

                <!-- đế laptop -->
                <path d="M128 236h272l-16 12H144z" fill="#e9d7da"/>
                <rect x="232" y="236" width="64" height="5" rx="2.5" fill="#cdb6ba"/>

                <!-- bóng thoại -->
                <rect x="52" y="122" width="96" height="34" rx="17" fill="#fff"/>
                <path d="M70 154l-6 12 16-10z" fill="#fff"/>
                <text
                    x="100" y="144" text-anchor="middle"
                    font-family="Be Vietnam Pro,sans-serif" font-size="13" font-weight="600"
                    fill="#3a1119"
                >Hello!</text>

                <!-- học sinh trái -->
                <path d="M54 252c0-30 14-44 34-44s34 14 34 44z" fill="#e77fae"/>
                <circle cx="88" cy="190" r="20" fill="#f6c7b0"/>
                <path d="M68 188c0-14 9-21 20-21s20 7 20 21c-5-6-12-8-20-8s-15 2-20 8z" fill="#3a1119"/>

                <!-- học sinh phải -->
                <path d="M404 252c0-30 14-44 34-44s34 14 34 44z" fill="#f39a4b"/>
                <circle cx="438" cy="190" r="20" fill="#f6c7b0"/>
                <path d="M418 188c0-14 9-21 20-21s20 7 20 21c-5-6-12-8-20-8s-15 2-20 8z" fill="#3a1119"/>

                <!-- bàn -->
                <rect x="18" y="248" width="484" height="14" rx="7" fill="#e2a08f"/>
                <rect x="40" y="262" width="440" height="34" fill="#c9786d"/>

            </svg>
        </section>

        <!-- Bên phải: form đăng nhập -->
        <section class="lp-card lf" aria-labelledby="lp-title">
            <h2 id="lp-title">Đăng nhập</h2>

            <?= $notice ?>

            <?php if ($error): ?>
                <div class="alert err" role="alert"><?= e($error) ?></div>
            <?php endif; ?>

            <form method="post" action="<?= e(url('login.php')) ?>" novalidate>
                <?= csrf_field() ?>

                <div>
                    <label for="u">Tên đăng nhập</label>
                    <input id="u" name="username" autocomplete="username" required maxlength="50" value="<?= e($username) ?>" <?= $username === '' ? 'autofocus' : '' ?>>
                </div>

                <div>
                    <label for="pw">Mật khẩu</label>
                    <input id="pw" name="password" type="password" autocomplete="current-password" required <?= $username !== '' ? 'autofocus' : '' ?>>
                </div>

                <div>
                    <button class="btn" type="submit">Đăng nhập</button>
                </div>
            </form>

            <div class="demo">
                <p class="note" style="margin:0">
                    Quên mật khẩu hoặc chưa có tài khoản? Liên hệ quản trị viên trung tâm để được cấp lại.
                </p>
            </div>
        </section>

    </main>

    <!-- Chân trang -->
    <footer class="lp-foot">
        <span>© <?= date('Y') ?> <?= e(APP_NAME) ?></span>
        <span>Cổng quản lý và học tập</span>
    </footer>
</div>
</body>
</html>
