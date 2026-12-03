<?php
require_once __DIR__ . "/store.php";
require_once __DIR__ . "/notify.php";

    $posts = Store::all('posts');
    $users = Store::all('users');
    
    $postTotal = count($posts);
    $usersTotal = count($users);
    
    $time = strval(round(microtime(true)));
    
    $usersToday = 0;
    $postsToday = 0;
    
    for ($i=0; $i < $postTotal; $i++) {
        if ($time - (strval($posts[$i]->time)) < 86400) {
            $postsToday++;
            // echo "\n time is $time and post time is " . $posts[$i]->time;
        }
    }
    
    for ($x=0; $x < $usersTotal; $x++) {
        if ($time - (strval($users[$x]->time)) < 86400) {
            $usersToday++;
        }
    }
    
    $response = Array (
                "totalPosts" => $postTotal,
                "totalUsers" => $usersTotal,
                "usersToday" => $usersToday,
                "postsToday" => $postsToday
            );
            
    echo json_encode($response);

?>