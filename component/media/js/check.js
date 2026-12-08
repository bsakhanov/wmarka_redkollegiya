import { JoomlaEditor, JoomlaEditorButton } from 'editor-api';
import { typograph } from 'editor-button.wmarka_redkollegiya';
import { proofread } from 'editor-button.wmarka_redkollegiya_proof';

/*
 * Webmarka Редколлегия: кнопка «Проверить текст» — типограф, затем вычитка, одной цепочкой. Типограф правит текст как при
 * сохранении; вычитка открывает одно окно находок. Если типограф не ответил, он сам показывает ошибку, а вычитка всё равно
 * идёт по текущему тексту. Функции — те же, что у кнопок «Типограф» и «Вычитка»: сценарии подключены через карту импорта.
 */
let running = false;

export const check = async (editor) => {
  if (running || !editor) return;
  running = true;
  try {
    await typograph(editor);
    await proofread(editor);
  } finally {
    running = false;
  }
};

JoomlaEditorButton.registerAction('wmarka-check', (editor) => check(editor || JoomlaEditor.getActive()));
