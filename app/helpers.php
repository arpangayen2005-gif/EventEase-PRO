<?php
function e(?string $v): string { return htmlspecialchars($v ?? '', ENT_QUOTES, 'UTF-8'); }
function url(string $path=''): string { return BASE_URL . '/' . ltrim($path, '/'); }
function go(string $path): never { header('Location: '.url($path)); exit; }
function csrf_token(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(32)); }
function csrf_check(): void {
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) { http_response_code(419); exit('Invalid form token. Refresh and try again.'); }
}
function user(): ?array { return $_SESSION['user'] ?? null; }
function require_login(): void { if (!user()) go('auth/login.php'); }
function require_admin(): void { require_login(); if (user()['role'] !== 'admin') { http_response_code(403); exit('Admin access required.'); } }
function money(float $n): string { return CURRENCY.number_format($n, 2); }
function flash(string $message): void { $_SESSION['flash']=$message; }
function take_flash(): ?string { $m=$_SESSION['flash']??null; unset($_SESSION['flash']); return $m; }
