async function postComment(button, postedBy, videoId, replyTo, containerClass) {
  var textarea = $(button).siblings("textarea");
  var spinner = $(button).siblings(".spinner");

  if (!textarea.length || !spinner.length) {
    console.error("Textarea or spinner not found near comment button");
    return;
  }

  let commentText = textarea.val().trim();
  if (!commentText) {
    Swal.fire('Empty Comment', 'Cannot insert an empty comment', 'warning');
    return;
  }

  try {
    spinner.show();

    // Call toxicity detection API
    const toxicityResponse = await fetch('http://127.0.0.1:5050/predict_comment', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ comment: commentText }),
    });

    spinner.hide();

    if (!toxicityResponse.ok) {
      throw new Error("Toxicity API error with status: " + toxicityResponse.status);
    }

    const toxicityData = await toxicityResponse.json();

    // If detected toxic, show warning and confirmation
    if (toxicityData.status === 'warning') {
      const confirmResult = await Swal.fire({
        title: 'Toxic Comment Detected',
        text: toxicityData.message,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Yes, post it',
        cancelButtonText: 'Cancel',
      });
    
      // If user denies, just return
      if (!confirmResult.isConfirmed) {
        return;
      }
    
      // If user confirms, show alert, then clear comment box
      await Swal.fire('Comment Removed', 'The comment is automatically deleted from the feed.', 'warning');
      textarea.val(''); // <-- This clears the textbox
    
      return;
    }
    
    // If non-toxic, post comment normally
    $.post("ajax/postComment.php", {
      commentText: commentText,
      postedBy: postedBy,
      videoId: videoId,
      responseTo: replyTo,
    })
    .done(function(response, textStatus, xhr) {
      if (typeof response === "string") {
        try {
          response = JSON.parse(response);
        } catch (parseError) {
          Swal.fire('Error', "Invalid response from server", 'error');
          return;
        }
      }

      if (response.status === "success") {
        textarea.val('');
        if (response.commentHtml && response.commentHtml.trim() !== '') {
          $("." + containerClass).prepend(response.commentHtml);
        }
        Swal.fire('Success', 'Comment posted successfully', 'success');
        return;
      }

      Swal.fire('Error', response.message || "Failed to post comment", 'error');
    })
    .fail(function(xhr, status, error) {
      Swal.fire('Error', 'Failed to post comment to server', 'error');
    });

  } catch (error) {
    spinner.hide();
    Swal.fire('Error', `Error posting comment: ${error.message || error}`, 'error');
  }
}
