<?php
class videoProcessor {
    private $con;
    private $allowedTypes = ["mp4"];
    private $ffprobePath;
    private $ffmpegPath;

    public function __construct($con) {
        $this->con = $con;
        // Full path to ffprobe and ffmpeg executables on macOS
        $this->ffprobePath = "/usr/local/bin/ffprobe";
        $this->ffmpegPath = "/usr/local/bin/ffmpeg";
    }

    public function upload($videoUploadData) {
        $targetDir = "uploads/videos/";
        $videoData = $videoUploadData->videoDataArray;
        
        // Ensure target directories exist
        if (!is_dir($targetDir)) {
            mkdir($targetDir, 0777, true);
        }
        if (!is_dir($targetDir . "thumbnails")) {
            mkdir($targetDir . "thumbnails", 0777, true);
        }
        
        // Generate unique sanitized filename
        $baseName = basename($videoData["name"]);
        $cleanName = str_replace(" ", "_", $baseName);
        $uniqueName = uniqid() . "_" . $cleanName;
        $tempFilePath = $targetDir . $uniqueName;

        // Validate uploaded data
        if (!$this->processData($videoData, $tempFilePath)) {
            return false;
        }

        // Move uploaded file from tmp to target folder
        if (!move_uploaded_file($videoData["tmp_name"], $tempFilePath)) {
            echo "Failed to move uploaded file.";
            return false;
        }

        // Insert video metadata into database
        if (!$this->insertVideoData($videoUploadData, $tempFilePath)) {
            echo "Failed to insert video info into database.";
            return false;
        }

        // Generate thumbnails
        if (!$this->generateThumbnails($tempFilePath)) {
            echo "Failed to generate thumbnails.";
            return false;
        }

        return true;
    }

    private function processData($videoData, $filePath) {
        $videoType = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        
        if (!$this->isValidType($videoType)) {
            echo "Invalid file type.";
            return false;
        }

        if ($this->hasError($videoData)) {
            echo "Upload error code: " . $videoData["error"];
            return false;
        }
        return true;
    }

    private function isValidType($type) {
        return in_array($type, $this->allowedTypes);
    }

    private function hasError($data) {
        return $data["error"] != 0;
    }

    private function insertVideoData($uploadData, $filePath) {
        $query = $this->con->prepare("INSERT INTO videos (title, uploadedBy, description, privacy, categories, filePath, views, duration) VALUES (:title, :uploadedBy, :description, :privacy, :categories, :filePath, :views, :duration)");
        $query->bindParam(":title", $uploadData->title);
        $query->bindParam(":uploadedBy", $uploadData->uploadedBy);
        $query->bindParam(":description", $uploadData->desc);
        $query->bindParam(":privacy", $uploadData->privacy);
        $query->bindParam(":categories", $uploadData->categories);
        $query->bindParam(":filePath", $filePath);
        $views = 0;
        $query->bindParam(":views", $views);
        $duration = "";
        $query->bindParam(":duration", $duration);
        return $query->execute();
    }

    public function generateThumbnails($filePath) {
        $thumbnailSize = "266x138";
        $numThumbnails = 3;
        $pathThumbnails = "uploads/videos/thumbnails";

        $duration = $this->getVideoDuration($filePath);
        $videoId = $this->con->lastInsertId();
        $this->updateDuration($duration, $videoId);

        for ($num = 1; $num <= $numThumbnails; $num++) {
            $imageName = uniqid() . ".jpg";
            $interval = ($duration * 0.8) / $numThumbnails * $num;
            $endThumbnailPath = "$pathThumbnails/$videoId-$imageName";

            $cmd = "$this->ffmpegPath -i \"$filePath\" -ss $interval -s $thumbnailSize -vframes 1 \"$endThumbnailPath\" 2>&1";

            $outputLog = [];
            exec($cmd, $outputLog, $returnCode);

            if ($returnCode != 0) {
                foreach ($outputLog as $line) {
                    echo $line . "<br>";
                }
                return false;
            }

            $query = $this->con->prepare("INSERT INTO thumbnails (videoId, filePath, selected) VALUES (:videoId, :filePath, :selected)");
            $query->bindParam(":videoId", $videoId);
            $query->bindParam(":filePath", $endThumbnailPath);
            $selected = $num === 1 ? 1 : 0;
            $query->bindParam(":selected", $selected);

            if (!$query->execute()) {
                echo "Error inserting thumbnail.";
                return false;
            }
        }

        return true;
    }

    private function getVideoDuration($filePath) {
        return (int) shell_exec("$this->ffprobePath -v error -show_entries format=duration -of default=noprint_wrappers=1:nokey=1 \"$filePath\"");
    }

    private function updateDuration($duration, $videoId) {
        $hours = floor($duration / 3600);
        $mins = floor(($duration % 3600) / 60);
        $secs = floor($duration % 60);

        $hours = ($hours < 1) ? "" : $hours . ":";
        $mins = ($mins < 10) ? "0" . $mins . ":" : $mins . ":";
        $secs = ($secs < 10) ? "0" . $secs : $secs;

        $formattedDuration = $hours . $mins . $secs;

        $query = $this->con->prepare("UPDATE videos SET duration = :duration WHERE id = :videoId");
        $query->bindParam(":duration", $formattedDuration);
        $query->bindParam(":videoId", $videoId);
        $query->execute();
    }
}
?>
