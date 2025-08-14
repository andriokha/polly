/**
 * @file
 * Provides custom functionality for the lexicon settings form.
 *
 * This is needed because core tabledrag can't handle regions properly without
 * help.
 *
 * @see https://www.drupal.org/project/drupal/issues/3089151
 */

((Drupal, once) => {
  'use strict';

  /**
   * Responds to a lexicon row being dropped.
   */
  function onDrop() {
    const droppedRow = this.rowObject.element;
    let el = droppedRow;
    while (el && !el.dataset?.pollyLexiconStatus) {
      el = el.previousElementSibling;
    }
    const newStatus = el?.dataset?.pollyLexiconStatus;
    if (newStatus === null) {
      return;
    }
    const statusField = droppedRow.querySelector('[data-polly-lexicon-status-field]');
    if (!statusField) {
      return;
    }
    statusField.value = newStatus;
  }

  Drupal.behaviors.pollyAdminLexicons = {
    attach(context) {
      once('pollyAdminLexiconForm', '[data-polly-lexicon-table]', context)
        .forEach(table => Drupal.tableDrag[table.id].onDrop = onDrop);
    },
  }

})(Drupal, once);
