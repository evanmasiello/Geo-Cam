<?php
header("Access-Control-Allow-Origin: https://geocam.app");
header("Access-Control-Allow-Credentials: true");
require_once __DIR__ . "/store.php";
require_once __DIR__ . "/notify.php";

require_once __DIR__ . "/passwordHelpers.php";

require_once __DIR__ . "/sessionHelpers.php";






if ($_SERVER['REQUEST_METHOD'] == 'POST' and isset($_POST["uname"]) and isset($_POST["pass"]) and (strlen($_POST["uname"]) > 0) and (strlen($_POST["pass"]) > 0)) {
    
    
    
        
        
        
        $nameUsers = "users";
        $file_nameUsers = $nameUsers . '.json';
       
        $locationUsers = $file_nameUsers;
        
        $uname = htmlspecialchars($_POST['uname']);
        
        $time = strval(round(microtime(true)));
        
        $userIsLegit = false;
        $usersNeedUpgrade = false;
        if (Store::has('users')) {
            
            $jsonDataUsers = json_encode(Store::all('users'));
            
            $jsonArrayUsers = json_decode($jsonDataUsers);
            
            for ($x = 0; $x < count($jsonArrayUsers); $x++) {
                if (strtolower($jsonArrayUsers[$x]->user) == strtolower($uname) and verifyPassword($_POST['pass'], $jsonArrayUsers[$x]->pass)) {
                    $userIsLegit = true;
                    $userID = $jsonArrayUsers[$x]->id;
                    if (isLegacyPasswordHash($jsonArrayUsers[$x]->pass)) {
                        // Upgrade a legacy SHA-256 hash now that the password is known.
                        $jsonArrayUsers[$x]->pass = hashPassword($_POST['pass']);
                        $usersNeedUpgrade = true;
                    }
                }
            }
            
        }
        
        if ($userIsLegit and $usersNeedUpgrade) {
            // Best effort: if this write fails the legacy hash still verifies.
            Store::save('users', $jsonArrayUsers);
        }

        if ($userIsLegit) {
        
            $session = bin2hex(random_bytes(32));
            
            $nameSesh = "sessions";
            $file_nameSesh = $nameSesh . '.json';
           
            $locationSesh = $file_nameSesh;
            
            if (Store::has('sessions')) {
                
                $jsonDataSesh = json_encode(Store::all('sessions'));
                
                $jsonArraySesh = json_decode($jsonDataSesh);
                $jsonArraySesh = pruneExpiredSessions(is_array($jsonArraySesh) ? $jsonArraySesh : []);
                
                $keptSesh = [];
                for ($x=0; $x < count($jsonArraySesh); $x++) {
                    if ($jsonArraySesh[$x]->userId != $userID) array_push($keptSesh, $jsonArraySesh[$x]);
                }
                
                $jsonArraySesh = $keptSesh;
                
                $newSet = Array (
                    "key" => hash("sha256", $session, false),
                    "userId" => $userID,
                    "time" => $time,
                );
                
                array_push($jsonArraySesh, $newSet);
                
            } else {
                
                $jsonArraySesh = Array (
                    "0" => Array (
                        "key" => hash("sha256", $session, false),
                        "userId" => $userID,
                        "time" => $time,
                    )
                );
                
            }
            
            // encode array to json
            $jsonSesh = json_encode($jsonArraySesh);
            
            if (Store::save('sessions', json_decode($jsonSesh))) {
                echo $session;
            } else {
                echo "bad";
            }
        
        }
        
        
} else {
    echo "bad";
}

?>