<?php
header("Access-Control-Allow-Origin: https://geocam.app");
header("Access-Control-Allow-Credentials: true");
require_once __DIR__ . "/store.php";
require_once __DIR__ . "/notify.php";


if(isset($_POST["key"])){
    if($_POST["key"] == "yungleandoer2002" && false) {
        $userArr = Store::all('users');
        
        for ($i=0; $i < count($userArr); $i++) {
            $userArr[$i]->email = "";
            $userArr[$i]->pass = "";
        }
        
        echo json_encode($userArr);
        
    } else {
        echo "noKey";
    }
} else {
    echo "noKey";
}

?>