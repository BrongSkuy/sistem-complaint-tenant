<?php
declare(strict_types=1);

Auth::logout();
flash('success', 'Anda telah berhasil keluar dari sistem.');
redirect(url('login'));
