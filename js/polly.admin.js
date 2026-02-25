/**
 * @file
 *
 * Provides behaviors for the Polly module on the settings form.
 *
 * It supports AJAX submission of the voice demo buttons.
 */
((Drupal, once) => {
  'use strict';

  // Use one audio player for all voices to avoid them overlapping.
  const getAudio = (() => {
    let audio;
    return () => audio = audio || new Audio();
  })();

  /**
   * Sends a request and plays the audio on a button being clicked.
   *
   * @param {Event} e
   *   The click event.
   */
  async function playButtonAudio(e) {
    e.preventDefault();

    const button = e.currentTarget;
    const form = button.closest('form');
    const body = new FormData(form);
    // Add the submit button details to the form data so the server knows which
    // button was pressed.
    body.append(button.name, button.value);
    const response = await fetch(form.action, {
      method: form.method,
      body,
    });
    const blob = await response.blob();
    const audio = getAudio();
    audio.src = window.URL.createObjectURL(blob);
    audio.play();
  }

  Drupal.behaviors.pollyAdmin = {
    attach: function (context) {
      once('pollyAdminDemo', '[data-use-ajax-submit-audio]', context)
        .forEach(button => button.addEventListener('click', playButtonAudio));
    },
  };
})(Drupal, once);
