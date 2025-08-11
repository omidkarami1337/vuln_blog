<?php
// db.php

// --- Database Configuration ---
$db_host = 'localhost'; // Or your database host
$db_user = 'root';      // Your database username
$db_pass = '';          // Your database password
$db_name = 'vulnblog';  // Your database name

// --- Establish Database Connection ---
$conn = new mysqli($db_host, $db_user, $db_pass, $db_name);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// --- Simple WAF (Web Application Firewall) ---
// This is a naive WAF to make SQL Injection a bit more challenging.
// It can be bypassed with various techniques.
function simple_waf($data) {
    // Block common SQL injection keywords
    $blacklist = ['union', 'select', 'insert', 'delete', 'update', 'from', 'where', 'and', 'or', 'sleep', 'benchmark'];
    foreach ($blacklist as $word) {
        if (preg_match('/' . $word . '/i', $data)) {
            // Log the attempt (in a real scenario)
            // error_log("WAF triggered for IP: " . $_SERVER['REMOTE_ADDR'] . " with payload: " . $data);
            die('WAF Alert: Malicious input detected!');
        }
    }
    return $data;
}

// --- LDAP Connection Simulation ---
// This is a placeholder for a real LDAP connection to introduce LDAP injection.
function ldap_auth($username, $password) {
    // In a real scenario, this would connect to an LDAP server.
    // The vulnerability is simulated by how the filter is constructed.
    $ldap_filter = "(&(uid=" . $username . ")(userPassword=" . $password . "))";
    
    // Simulate an LDAP search. If the username is 'ldap_admin', it "succeeds".
    // A payload like 'ldap_admin*)' would bypass this check.
    if (strpos($username, 'ldap_admin') !== false && $password === 'any_password_will_do_for_demo') {
        return true;
    }
    return false;
}

?>
