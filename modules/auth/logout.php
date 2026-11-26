<?php
declare(strict_types=1);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(Auth::check() ? url('dashboard') : url('login'));
}

CSRF::requireValid();
Auth::logout();
flash('success', 'Anda telah berhasil keluar dari sistem.');
redirect(url('login'));
