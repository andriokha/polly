/**
 * @file
 *
 * Provides behaviors for the Polly module on the settings form.
 *
 * It adds the 'Demo this voice' buttons.
 *
 * @todo Add accessible lables for the buttons.
 */
((Drupal, once) => {
  'use strict';

  // Use one audio player for all voices to avoid them overlapping.
  const getAudio = (() => {
    let audio;
    return () => audio = audio || new Audio();
  })();

  Drupal.behaviors.pollyAdmin = {
    attach: function (context) {
      once('pollyAdminDemo', '[data-polly-engine][data-polly-language][data-polly-voice]', context)
        .forEach(element => {
          const languageCode = element.dataset.pollyLanguage;
          const button = document.createElement('button');
          // @todo Add accessible label.
          button.textContent = Drupal.t("Demo this voice");
          button.type = 'button';
          button.classList.add('button')

          const engine = element.dataset.pollyEngine;
          const voice = element.dataset.pollyVoice;

          button.addEventListener('click', async (e) => {
            const selector = `[data-polly-demo-text][data-polly-language="${languageCode}"][data-polly-engine="${engine}"]`;
            const textArea = document.querySelector(selector);
            if (!textArea || !textArea.value.trim()) {
              return;
            }

            let data = new FormData();
            data.append('engine', engine);
            data.append('language', languageCode);
            data.append('voice', voice);
            data.append('text', textArea.value);

            // @todo Gracefully handle errors.
            const response = await fetch(Drupal.url('polly/synthesize'), {
              method: 'POST',
              body: data
            });
            const blob = await response.blob();
            const audio = getAudio();
            audio.src = window.URL.createObjectURL(blob);
            audio.play();
          });

          element.appendChild(button);
        });
    },
  };
})(Drupal, once);
