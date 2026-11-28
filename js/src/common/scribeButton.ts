/**
 * The Guide button as Scribe's toolbar knows it. Shared by both bundles: the
 * forum gives it something to do, the admin only needs Scribe's toolbar
 * builder to be able to offer it for placing.
 */

export const NODE = 'ernestdefoeGuide';

export const BUTTON = {
  key: NODE,
  icon: 'fas fa-list-check',
  label: 'guide',
  translationKey: 'ernestdefoe-stepwise.lib.composer.button',
};

export function onScribe(handler: (scribe: any) => void): void {
  if (typeof flarum === 'undefined' || !flarum.reg || !('ernestdefoe-scribe' in flarum.extensions)) return;

  flarum.reg.onLoad('ernestdefoe-scribe', 'registry', handler);
}
