<?php
// Common functions used by every page.
// Each page starts with:  require __DIR__ . '/../includes/functions.php';

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/db.php';

ini_set('session.cookie_httponly', 1);   // JavaScript cannot read the session cookie
session_start();


// ================= Output & page helpers =================

// Escape text before printing it in HTML (stops XSS attacks).
function e($value)
{
    if ($value === null) {
        return '';
    }
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

// Builds a link from the project folder, e.g. url('login.php') -> /sasindu/login.php
function url($path = '')
{
    return BASE_URL . '/' . ltrim($path, '/');
}

function redirect($path)
{
    header('Location: ' . url($path));
    exit;
}

// Reload the same page (used after a form is submitted).
function back()
{
    header('Location: ' . $_SERVER['REQUEST_URI']);
    exit;
}

// Save a message to show on the next page (success / error / info).
function flash($type, $message)
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

// Get the saved messages and remove them so they only show once.
function flashes()
{
    $messages = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $messages;
}


// ================= Forms =================

function is_post()
{
    return $_SERVER['REQUEST_METHOD'] === 'POST';
}

// Read a value from the submitted form.
function input($key, $default = '')
{
    if (!isset($_POST[$key])) {
        return $default;
    }
    if (is_string($_POST[$key])) {
        return trim($_POST[$key]);
    }
    return $_POST[$key];   // arrays (e.g. checkboxes)
}

// CSRF protection: every form has a hidden secret token. If a POST request comes
// without the right token it was not sent from our own site, so we block it.
function csrf_token()
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field()
{
    return '<input type="hidden" name="_token" value="' . csrf_token() . '">';
}

if (is_post()) {
    $sentToken = $_POST['_token'] ?? '';
    if (!is_string($sentToken) || !hash_equals(csrf_token(), $sentToken)) {
        die('Your session has expired. Please go back, refresh the page and try again.');
    }
}


// ================= Login & roles =================

// The logged in user (or null if nobody is logged in).
function user()
{
    return $_SESSION['user'] ?? null;
}

// user_id of the logged in user
function uid()
{
    if (!user()) {
        return 0;
    }
    return (int) user()['user_id'];
}

// client_id (for clients) or freelancer_id (for freelancers)
function profile_id()
{
    if (!user()) {
        return 0;
    }
    return (int) user()['profile_id'];
}

function login_user($u)
{
    // new session id after login (prevents session fixation)
    session_regenerate_id(true);

    $profileId = null;
    if ($u['role'] == 'client') {
        $profileId = get_value('SELECT client_id FROM clients WHERE user_id = ?', [$u['user_id']]);
    }
    if ($u['role'] == 'freelancer') {
        $profileId = get_value('SELECT freelancer_id FROM freelancers WHERE user_id = ?', [$u['user_id']]);
    }

    $_SESSION['user'] = [
        'user_id'    => $u['user_id'],
        'full_name'  => $u['full_name'],
        'email'      => $u['email'],
        'role'       => $u['role'],
        'profile_id' => $profileId,
    ];

    run_query('UPDATE users SET last_login = NOW() WHERE user_id = ?', [$u['user_id']]);
}

// The dashboard page of each role.
function home_for($role)
{
    if ($role == 'admin')      return 'admin/index.php';
    if ($role == 'manager')    return 'manager/index.php';
    if ($role == 'client')     return 'client/index.php';
    if ($role == 'freelancer') return 'freelancer/index.php';
    return 'index.php';
}

function require_login()
{
    if (!user()) {
        flash('error', 'Please log in first.');
        redirect('login.php');
    }
}

// Only allow some roles to open a page.
// require_role('admin')  or  require_role(['client', 'freelancer'])
function require_role($roles)
{
    require_login();

    if (!is_array($roles)) {
        $roles = [$roles];
    }
    if (!in_array(user()['role'], $roles)) {
        flash('error', 'You are not allowed to open that page.');
        redirect(home_for(user()['role']));
    }
}


// ================= Formatting =================

function money($amount)
{
    return CURRENCY . number_format((float) $amount, 2);
}

function fdate($date, $format = 'd M Y')
{
    if (!$date) {
        return '-';
    }
    return date($format, strtotime($date));
}

// in_progress -> In Progress
function label($text)
{
    return ucwords(str_replace('_', ' ', $text));
}

// Coloured status label. The colour comes from the CSS class (badge-open, badge-paid ...)
function badge($status)
{
    $status = $status ?? '';
    return '<span class="badge badge-' . e($status) . '">' . e(label($status)) . '</span>';
}

// Shows a rating as stars, e.g. 4.3 -> ★★★★☆ 4.3
function stars($rating)
{
    $rating = (float) $rating;
    $full = (int) round($rating);
    $empty = 5 - $full;

    $html = '<span class="stars" title="' . number_format($rating, 2) . '">';
    for ($i = 0; $i < $full; $i++) {
        $html .= '★';
    }
    $html .= '<span class="off">';
    for ($i = 0; $i < $empty; $i++) {
        $html .= '★';
    }
    $html .= '</span> <small>' . number_format($rating, 1) . '</small></span>';
    return $html;
}

function progress_bar($percent)
{
    $percent = (int) $percent;
    if ($percent < 0)   $percent = 0;
    if ($percent > 100) $percent = 100;
    return '<div class="progress"><div style="width:' . $percent . '%"></div><span>' . $percent . '%</span></div>';
}

// <option> tags for a dropdown, built from database rows.
// options($categories, 'category_id', 'name', $selectedId, '-- Select --')
function options($rows, $valueKey, $labelKey, $selected = null, $placeholder = '')
{
    $html = '';
    if ($placeholder != '') {
        $html .= '<option value="">' . e($placeholder) . '</option>';
    }
    foreach ($rows as $r) {
        $isSelected = ((string) $r[$valueKey] === (string) $selected) ? ' selected' : '';
        $html .= '<option value="' . e($r[$valueKey]) . '"' . $isSelected . '>' . e($r[$labelKey]) . '</option>';
    }
    return $html;
}

// <option> tags from a simple list, e.g. ['active', 'suspended']
function enum_options($values, $selected = null, $placeholder = '')
{
    $html = '';
    if ($placeholder != '') {
        $html .= '<option value="">' . e($placeholder) . '</option>';
    }
    foreach ($values as $v) {
        $isSelected = ((string) $v === (string) $selected) ? ' selected' : '';
        $html .= '<option value="' . e($v) . '"' . $isSelected . '>' . e(label($v)) . '</option>';
    }
    return $html;
}

// A small form with one button, for actions like Delete / Accept / Suspend.
// $fields are hidden inputs sent with the form, e.g. ['action' => 'delete', 'id' => 5]
function action_button($text, $fields, $class = 'btn-sm', $confirmMessage = '')
{
    $onsubmit = '';
    if ($confirmMessage != '') {
        $onsubmit = ' onsubmit="return confirm(\'' . e($confirmMessage) . '\')"';
    }

    $html = '<form method="post" class="inline"' . $onsubmit . '>' . csrf_field();
    foreach ($fields as $name => $value) {
        $html .= '<input type="hidden" name="' . e($name) . '" value="' . e($value) . '">';
    }
    $html .= '<button class="btn ' . e($class) . '">' . e($text) . '</button></form>';
    return $html;
}

// Prints any list of rows as a table (used on the reports page).
// $moneyCols = columns to show as money, $badgeCols = columns to show as a status badge
function render_table($data, $moneyCols = [], $badgeCols = [])
{
    if (count($data) == 0) {
        return '<p class="muted">No records found.</p>';
    }

    $html = '<div class="table-wrap"><table><thead><tr>';
    foreach (array_keys($data[0]) as $column) {
        $html .= '<th>' . e(label($column)) . '</th>';
    }
    $html .= '</tr></thead><tbody>';

    foreach ($data as $row) {
        $html .= '<tr>';
        foreach ($row as $column => $value) {
            if (in_array($column, $moneyCols)) {
                $html .= '<td class="num">' . money($value) . '</td>';
            } elseif (in_array($column, $badgeCols)) {
                $html .= '<td>' . badge($value) . '</td>';
            } else {
                $html .= '<td>' . e($value) . '</td>';
            }
        }
        $html .= '</tr>';
    }
    $html .= '</tbody></table></div>';
    return $html;
}

// Download the rows as a CSV file (opens in Excel).
function send_csv($filename, $data)
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');

    $file = fopen('php://output', 'w');
    if (count($data) > 0) {
        fputcsv($file, array_keys($data[0]));   // header row
        foreach ($data as $row) {
            fputcsv($file, $row);
        }
    }
    fclose($file);
    exit;
}

// Average rating a client got from freelancers.
function client_rating($userId)
{
    return (float) get_value("SELECT IFNULL(AVG(rating), 0) FROM reviews
                              WHERE reviewee_user_id = ? AND reviewer_role = 'freelancer'", [$userId]);
}
