<?php
require __DIR__ . '/includes/functions.php';

$_SESSION = [];
session_destroy();
session_start();
flash('success', 'You have been logged out.');
redirect('login.php');
