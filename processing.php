<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once("assets/includes/header.php");
require_once("assets/includes/classes/VideoUploadData.php");
require_once("assets/includes/classes/videoProcessor.php");

if(!isset($_POST["uploadButton"])){
    echo "No file sent to page.";
    exit();
}

if (!isset($userLoggedInObj) || !isset($con)) {
    echo "Error: Required objects missing.";
    exit();
}

try {
    $videoUploadData = new videoUploadData(
        $_FILES["fileInput"],
        $_POST["titleInput"],
        $_POST["descInput"],
        $_POST["privacyInput"],
        $_POST["categoriesInput"],
        $userLoggedInObj->getUsername()
    );

    $videoProcessor = new videoProcessor($con);
    $wasSuccessful = $videoProcessor->upload($videoUploadData);

    if($wasSuccessful){
        echo "Upload successful";
    } else {
        echo "Upload failed.<br>";
        if(method_exists($videoProcessor, 'getErrors')){
            print_r($videoProcessor->getErrors());
        } else {
            echo "No error details available.";
        }
    }
} catch(Exception $ex) {
    echo "Exception occurred: " . $ex->getMessage();
}
?>
