import app from 'flarum/admin/app';
import { BUTTON, onScribe } from '../common/scribeButton';

/*
 * Scribe's toolbar builder learns the Guide button here, so it can be placed.
 * The settings are the `extend` export below.
 */
app.initializers.add('ernestdefoe/stepwise', () => {
  onScribe((scribe) =>
    scribe.registerButton?.({
      ...BUTTON,
      run: () => {
        /* The forum bundle runs it; the admin only places the button on the toolbar. */
      },
    })
  );
});

export { default as extend } from './extend';
