<?php
// Test if password is MD5 hashed
$hash = 'bfac57b733c1eaa326556106b87f7a22';
$knownPasswords = ['hotel6', 'hk_hotel6_pass', 'password', '123456', '', 'admin', 'hk_hotel6'];

foreach ($knownPasswords as $pwd) {
    $md5 = md5($pwd);
    if ($md5 === $hash) {
        echo "Found: password is '$pwd'\n";
        exit;
    }
}

echo "Password not found in common list. Hash is: $hash\n";

// Let's also check what it might hash to
foreach ($knownPasswords as $pwd) {
    echo "$pwd => " . md5($pwd) . "\n";
}
?>