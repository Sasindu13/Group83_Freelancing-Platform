<?php
// Database connection using PDO.
// All queries use prepared statements (the ? placeholders) so user input
// can never be mixed into the SQL text -> protects against SQL injection.

try {
    $conn = new PDO(
        'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4',
        DB_USER,
        DB_PASS
    );
    // throw an exception when a query fails (so we can catch it)
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    // return rows as ['column' => value] arrays
    $conn->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    // send the real prepared statement to MySQL (numbers come back as numbers)
    $conn->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
} catch (PDOException $e) {
    die('<h2>Could not connect to the database</h2>
         <p>Import database/freelancer.sql and check the settings in config.php.</p>
         <p>' . htmlspecialchars($e->getMessage()) . '</p>');
}


// Runs a query (INSERT / UPDATE / DELETE or SELECT) and returns the statement.
function run_query($sql, $params = [])
{
    global $conn;
    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

// Returns all the rows of a SELECT query.
function get_all($sql, $params = [])
{
    $stmt = run_query($sql, $params);
    return $stmt->fetchAll();
}

// Returns only the first row (or null if nothing was found).
function get_one($sql, $params = [])
{
    $stmt = run_query($sql, $params);
    $row = $stmt->fetch();
    if ($row === false) {
        return null;
    }
    return $row;
}

// Returns a single value, e.g. SELECT COUNT(*) ...
function get_value($sql, $params = [])
{
    $stmt = run_query($sql, $params);
    return $stmt->fetchColumn();
}

// Calls a stored procedure.
// A procedure can return more than one result set (sp_freelancer_report returns 2),
// so this returns an array of result sets: $sets[0] is the first table, $sets[1] the second...
function call_procedure($sql, $params = [])
{
    $stmt = run_query($sql, $params);
    $sets = [];
    do {
        if ($stmt->columnCount() > 0) {   // only SELECT results have columns
            $sets[] = $stmt->fetchAll();
        }
    } while ($stmt->nextRowset());
    $stmt->closeCursor();
    return $sets;
}

// Turns a database error into a message the user can understand.
// The numbers are MySQL error codes.
function db_error($e)
{
    $code = $e->errorInfo[1] ?? 0;
    $message = $e->errorInfo[2] ?? $e->getMessage();

    if ($code == 1644) {
        // our own error, raised with SIGNAL inside a trigger or procedure
        return $message;
    }
    if ($code == 1062) {
        return 'This record already exists.';
    }
    if ($code == 1451) {
        return 'This record cannot be deleted because other data is linked to it.';
    }
    if ($code == 3819 || $code == 4025) {
        return 'Invalid value: ' . $message;   // a CHECK constraint failed
    }
    return 'Database error: ' . $message;
}
