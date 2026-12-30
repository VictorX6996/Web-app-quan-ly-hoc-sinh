// Nút mắt bật/tắt hiện mật khẩu cho mọi ô mật khẩu
document.querySelectorAll('input[type=password]').forEach(function (inp) {
  // Bọc ô mật khẩu trong một khung để đặt nút mắt bên trong
  var wrap = document.createElement('div');
  wrap.className = 'pw-wrap';
  inp.parentNode.insertBefore(wrap, inp);
  wrap.appendChild(inp);
  // Tạo nút mắt
  var btn = document.createElement('button');
  btn.type = 'button';
  btn.className = 'pw-eye';
  btn.setAttribute('aria-label', 'Hiện mật khẩu');
  btn.setAttribute('aria-pressed', 'false');
  // Biểu tượng mắt mở; mắt có gạch chéo khi đang hiện mật khẩu
  var eye = '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>';
  var on = eye + '</svg>';
  var off = eye + '<path d="M3 3l18 18"/></svg>';
  btn.innerHTML = on;
  // Bấm: đổi giữa hiện và ẩn mật khẩu, đổi biểu tượng và nhãn đọc màn hình
  btn.addEventListener('click', function () {
    var show = inp.type === 'password';
    inp.type = show ? 'text' : 'password';
    btn.innerHTML = show ? off : on;
    btn.setAttribute('aria-label', show ? 'Ẩn mật khẩu' : 'Hiện mật khẩu');
    btn.setAttribute('aria-pressed', show ? 'true' : 'false');
    inp.focus();
  });
  wrap.appendChild(btn);
  // Khi gửi form thì ẩn lại mật khẩu
  if (inp.form) inp.form.addEventListener('submit', function () { inp.type = 'password'; });
});

// Trang giới thiệu: cộng lại giá tháng khi khách đổi cấu hình tự chọn
document.querySelectorAll('[data-tong]').forEach(function (o) {
  var form = o.closest('form');
  form.addEventListener('change', function () {
    var tong = 0;
    form.querySelectorAll('input[data-gia]:checked').forEach(function (i) { tong += Number(i.dataset.gia); });
    o.textContent = tong.toLocaleString('vi-VN');
  });
});
