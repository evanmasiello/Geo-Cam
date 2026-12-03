<?php
header("Access-Control-Allow-Origin: https://geocam.app");
header("Access-Control-Allow-Credentials: true");
require_once __DIR__ . "/store.php";
require_once __DIR__ . "/notify.php";


if(isset($_POST["id"])) {
//if (false) {

$postData = json_encode(Store::all('posts'));

//echo $postData;

$posts = json_decode($postData);

//foreach ($posts as $post) {

$users = Store::all('users');

$userNameById = [];
if (is_array($users)) {
    foreach ($users as $userRow) {
        if (isset($userRow->id)) $userNameById[$userRow->id] = $userRow->user;
    }
}

$notFound = true;

$searchId = $_POST["id"];

for ($i = count($posts) - 1; $i >= 0 && $notFound; $i--) {
    
    if ($posts[$i]->id == $searchId) {
        
        $notFound = false;
        
        if (isset($posts[$i]->comments) && $posts[$i]->comments != null) {
            $posts[$i]->commentCount = count(json_decode($posts[$i]->comments));
            
            $postCommArr = json_decode($posts[$i]->comments);
            
            for ($v=0; $v < count($postCommArr); $v++) {
                if (isset($userNameById[$postCommArr[$v]->user])) {
                    $postCommArr[$v]->userName = $userNameById[$postCommArr[$v]->user];
                }
            }
            
            $posts[$i]->comments = json_encode($postCommArr);
            $commentsResponse = json_encode($postCommArr);
            
        } else {
            $commentsResponse = json_encode([]);
        }
        
    }
}

echo $commentsResponse;

} else {
    echo json_encode([]);
}

?>