/**
 * @file
 * Provides JS functionality for audio-custom component.
 */
((Drupal, once) => {

  'use strict';

  /**
   * Themes the duration of the audio.
   *
   * @param {number} duration
   *   A floating point number indicating the duration of the audio in seconds.
   *
   * @returns {string}
   *   The formatted duration.
   */
  Drupal.theme.pollyMediaAudioCustomDuration = duration => {
    const minutes = Math.floor(duration / 60);
    const seconds = ('0' + Math.floor(duration - minutes * 60)).slice(-2);
    return `${minutes}:${seconds}`;
  }

  Drupal.behaviors.pollyMediaAudioCustom = {
    attach: function (context) {
      once('pollyMediaAudioCustom', '[data-polly-audio-custom]', context)
        .forEach(element => {
          const audio = element.querySelector('[data-polly-audio-custom-audio]');
          if (!audio) {
            return;
          }

          // Set the duration now if available, or when it becomes available.
          const setDuration = ()=> {
            const durationElement = element.querySelector('[data-polly-audio-custom-duration]');
            if (durationElement) {
              durationElement.textContent = Drupal.theme('pollyMediaAudioCustomDuration', audio.duration);
            }
          }
          if (!Number.isNaN(audio.duration)) {
            setDuration();
          }
          else {
            audio.addEventListener('loadedmetadata', setDuration);
          }

          const play = element.querySelector('[data-polly-audio-custom-play]');
          play?.addEventListener('click', audio.play.bind(audio));

          const pause = element.querySelector('[data-polly-audio-custom-pause]');
          pause?.addEventListener('click', audio.pause.bind(audio));

          audio.addEventListener('play', () => {
            playPause.dataset.pollyAudioCustomPlayPause = 'pause';
            // Pause any other sources.
            Array.from(document.querySelectorAll('[data-polly-audio-custom-audio]'))
              .filter(element => element !== audio)
              .map((element) => element.pause());
          });

          audio.addEventListener('pause', () => {
            playPause.dataset.pollyAudioCustomPlayPause = 'play';
          });

          const playPause = element.querySelector('[data-polly-audio-custom-play-pause]');
          playPause?.addEventListener('click', () => {
            if (audio.duration > 0 && !audio.paused) {
              audio.pause();
            }
            else {
              audio.play();
            }
          });
        });
    },
  };
})(Drupal, once);
