<?php

/**
 * BAD CODE EXAMPLE - For Sentinel AI Testing and Demonstration
 * 
 * This file intentionally contains various code quality issues, security vulnerabilities,
 * and architectural problems to demonstrate Sentinel AI's analysis capabilities.
 * 
 * ⚠️ WARNING: This code contains security vulnerabilities and should NEVER be used in production!
 */

/**
 * Example of a "God Class" with too many responsibilities and dependencies
 * Issues: Violates Single Responsibility Principle, too many dependencies
 */
class BadUserManager
{
    // This method has too many parameters (code smell)
    public function processUserData($userId, $name, $email, $phone, $address, $city, $state, $zip, $country, $preferences, $settings)
    {
        // 🚨 SECURITY VULNERABILITY: SQL Injection
        $query = "SELECT * FROM users WHERE id = " . $_GET['id'];
        
        // 🚨 SECURITY VULNERABILITY: XSS (Cross-Site Scripting)
        echo $_POST['name'];
        
        // 🚨 SECURITY VULNERABILITY: Remote Code Execution
        eval($_GET['code']);
        
        // 🚨 SECURITY VULNERABILITY: Path Traversal
        include $_GET['file'] . '.php';
        
        // Code complexity issue: Deep nesting
        if ($userId > 0) {
            if ($name !== '') {
                if ($email !== '') {
                    if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
                        if ($phone !== '') {
                            if ($address !== '') {
                                // Too deeply nested
                                return true;
                            }
                        }
                    }
                }
            }
        }
        
        return false;
    }
    
    // Violation of PSR-12 (missing spaces, bad formatting)
    public function badFormatting(){
        if(true){
            $variable=$this->someMethod();
        }
    }
    
    // God class pattern - constructor with too many dependencies
    public function __construct(
        DatabaseManager $db,
        CacheManager $cache,
        Logger $logger,
        EmailService $email,
        PaymentProcessor $payment,
        NotificationService $notifications,
        SecurityManager $security,
        ConfigManager $config,
        FileManager $files,
        ApiClient $api,
        ValidationService $validator,
        ReportGenerator $reports,
        AuditLogger $audit,
        SessionManager $session,
        PermissionChecker $permissions
    ) {
        // Constructor with way too many dependencies
    }
    
    // 🚨 SECURITY VULNERABILITY: Hardcoded credentials
    private function connectToDatabase() 
    {
        $password = 'admin123'; // Hardcoded password
        $apiKey = 'sk-1234567890abcdef'; // Hardcoded API key
        
        return new PDO('mysql:host=localhost;dbname=app', 'root', $password);
    }
    
    // Code duplication example
    public function sendWelcomeEmail($user) 
    {
        $subject = 'Welcome!';
        $body = 'Welcome to our application, ' . $user['name'];
        $headers = 'From: noreply@example.com';
        mail($user['email'], $subject, $body, $headers);
        
        // Log the action
        error_log('Welcome email sent to: ' . $user['email']);
    }
    
    // More code duplication (similar to above)
    public function sendPasswordResetEmail($user) 
    {
        $subject = 'Password Reset';
        $body = 'Reset your password, ' . $user['name'];
        $headers = 'From: noreply@example.com';
        mail($user['email'], $subject, $body, $headers);
        
        // Log the action
        error_log('Password reset email sent to: ' . $user['email']);
    }
}

// Missing proper namespace and file structure
// Violation: Multiple classes in one file
class AnotherBadClass extends BadUserManager
{
    // Exact code duplication
    public function processUserData($userId, $name, $email, $phone, $address, $city, $state, $zip, $country, $preferences, $settings)
    {
        $query = "SELECT * FROM users WHERE id = " . $_GET['id'];
        echo $_POST['name'];
        eval($_GET['code']);
        
        if ($userId > 0) {
            if ($name !== '') {
                if ($email !== '') {
                    if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
                        if ($phone !== '') {
                            if ($address !== '') {
                                return true;
                            }
                        }
                    }
                }
            }
        }
        
        return false;
    }
    
    // 🚨 SECURITY VULNERABILITY: Unsafe file operations
    public function uploadFile() 
    {
        $filename = $_POST['filename'];
        $content = $_POST['content'];
        
        // No validation - allows path traversal and arbitrary file write
        file_put_contents('/uploads/' . $filename, $content);
    }
    
    // 🚨 SECURITY VULNERABILITY: LDAP Injection
    public function authenticateUser($username, $password) 
    {
        $ldapConn = ldap_connect('ldap://localhost');
        $filter = "(uid=" . $username . ")"; // No escaping
        return ldap_search($ldapConn, 'dc=example,dc=com', $filter);
    }
}

// Global variables (anti-pattern)
$GLOBALS['config'] = array(
    'db_password' => 'secret123',
    'api_key' => 'hardcoded-key'
);

// Functions in global namespace (should be in classes)
function insecure_hash($password) 
{
    return md5($password); // Weak hashing algorithm
}

function debug_function($data) 
{
    // 🚨 SECURITY VULNERABILITY: Information disclosure
    var_dump($data);
    print_r($_SERVER);
    phpinfo();
}

// 🚨 SECURITY VULNERABILITY: Unsafe deserialization
function process_session_data($data) 
{
    return unserialize($data); // Can lead to object injection
}

/**
 * Issues this file demonstrates:
 * 
 * SECURITY VULNERABILITIES:
 * - SQL Injection
 * - Cross-Site Scripting (XSS) 
 * - Remote Code Execution (eval)
 * - Path Traversal
 * - Hardcoded credentials
 * - Unsafe file operations
 * - LDAP Injection
 * - Weak password hashing
 * - Information disclosure
 * - Unsafe deserialization
 * 
 * CODE QUALITY ISSUES:
 * - God class anti-pattern
 * - Too many method parameters
 * - Violation of Single Responsibility Principle
 * - Deep nesting / high cyclomatic complexity
 * - Code duplication
 * - Poor formatting (PSR-12 violations)
 * - Missing type hints
 * - Global variables
 * - Multiple classes per file
 * - Missing namespaces
 * - Inappropriate use of global functions
 * 
 * ARCHITECTURAL ISSUES:
 * - Tight coupling
 * - Dependency injection violations
 * - Missing abstractions
 * - Violation of SOLID principles
 */
