<?php
header("Access-Control-Allow-Origin: https://geocam.app");
header("Access-Control-Allow-Credentials: true");
require_once __DIR__ . "/store.php";
require_once __DIR__ . "/notify.php";





if(isset($_POST["id"]) and isset($_POST["session"]) and Store::has('sessions')){
    
    
        
        
    
    try {
    
    
    $session = $_POST["session"];
    
    $sessions = Store::all('sessions');
    
    $sessionHash = hash("sha256", $session, false);
    
    $validSession = false;
    
    $response = 0;
    
    for ($r=0; $r < count($sessions); $r++) {
        if ($sessionHash == $sessions[$r]->key && (time() - intval($sessions[$r]->time)) < 7776000) {
            $uID = $sessions[$r]->userId;
            
            $users = Store::all('users');
    
            for ($m=0; $m < count($users); $m++) {
                if ($users[$m]->id == $uID) {
                    
                    //error_log("user id is: " . $users[$m]->id);
                    
                    //error_log("email is verified: " . $users[$m]->emailIsVerified);
                    
                    if ($users[$m]->emailIsVerified) {
                        $validSession = true;
                        $userIDStore = $m;
                        
                        $userLikes = json_decode($users[$m]->likes);
                        
                        for ($i=0; $i < count($userLikes); $i++) {
                            if ($userLikes[$i] == $_POST["id"]) $validSession = false;
                        }
                        
                    } else {
                        
                        //error_log("email is not confirmed");
                        
                        $response = "emailNotConfirmed";
                    }
                } else {
                    //$response = 0;
                }
            }
            
        }
    }
    
    if ($validSession) {
    
        $id = $_POST["id"];
        $filename = "../posts/posts.json";
        $posts = Store::all('posts');
    
        $posts = array_values($posts);
        $postFound = false;
        $postIndex = -1;
        $low = 0;
        $high = count($posts) - 1;
        while ($low <= $high && !$postFound) {
            $mid = floor(($low + $high) / 2);
            if ($posts[$mid]->id == $id) {
                $postFound = true;
                $postIndex = $mid;
            } else if ($id < $posts[$mid]->id) {
                $high = $mid - 1;
            } else {
                $low = $mid + 1;
            }
        }

        if ($postFound) {
            $posts[$postIndex]->likes = $posts[$postIndex]->likes + 1;
            array_push($userLikes, $posts[$postIndex]->id);
        }
        
        $users[$userIDStore]->likes = json_encode($userLikes);
    
        $json = json_encode($posts);
        
        if (Store::save('posts', json_decode($json)) and Store::save('users', $users)) {
            $response = 1;
            sendMessage("Nice! " . $users[$userIDStore]->user . " just liked a post! It was the " . ordinal(count(json_decode($users[$userIDStore]->likes))) . " post that they've liked");
            logAction($users[$userIDStore]->user . " (user id " . $users[$userIDStore]->id . ") liked post #" . $posts[$id]->id . " It was the " . ordinal(count(json_decode($users[$userIDStore]->likes))) . " post that they've liked");
        } else {
            $response = 0;
        }
    
    }
    
        
    } catch (Throwable $e) {
       //echo 'And my error is: ' . $e->getMessage();
    }
    
    
} else {
    $response = 0;
}

echo $response;




?>