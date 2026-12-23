<?php
declare(strict_types=1);

logout_user();
session_start();
set_flash('info', 'Anda telah keluar dari Sistem Klinik.');
redirect('index.php?page=login');
