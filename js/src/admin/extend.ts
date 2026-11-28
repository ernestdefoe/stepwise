import app from 'flarum/admin/app';
import Admin from 'flarum/common/extenders/Admin';

/** The settings (currency, web-address images, photo limits) and who may upload guide photos. */
export default [
  new Admin()
    .setting(() => ({
      setting: 'ernestdefoe-stepwise.currency',
      type: 'select',
      label: app.translator.trans('ernestdefoe-stepwise.admin.settings.currency_label'),
      help: app.translator.trans('ernestdefoe-stepwise.admin.settings.currency_help'),
      // Keys are currency codes (letters), so the browser keeps this order.
      options: {
        USD: 'USD $',
        EUR: 'EUR €',
        GBP: 'GBP £',
        CAD: 'CAD $',
        AUD: 'AUD $',
        NZD: 'NZD $',
        JPY: 'JPY ¥',
        CHF: 'CHF',
        SEK: 'SEK kr',
        NOK: 'NOK kr',
        DKK: 'DKK kr',
        PLN: 'PLN zł',
        CZK: 'CZK Kč',
        BRL: 'BRL R$',
        MXN: 'MXN $',
        INR: 'INR ₹',
        CNY: 'CNY ¥',
        KRW: 'KRW ₩',
        ZAR: 'ZAR R',
        TRY: 'TRY ₺',
      },
    }))
    .setting(() => ({
      setting: 'ernestdefoe-stepwise.image_urls',
      type: 'boolean',
      label: app.translator.trans('ernestdefoe-stepwise.admin.settings.image_urls_label'),
      help: app.translator.trans('ernestdefoe-stepwise.admin.settings.image_urls_help'),
    }))
    .setting(() => ({
      setting: 'ernestdefoe-stepwise.photo_max_mb',
      type: 'number',
      min: 1,
      max: 50,
      label: app.translator.trans('ernestdefoe-stepwise.admin.settings.photo_max_mb_label'),
      help: app.translator.trans('ernestdefoe-stepwise.admin.settings.photo_max_mb_help'),
    }))
    .setting(() => ({
      setting: 'ernestdefoe-stepwise.photo_max_px',
      type: 'number',
      min: 400,
      max: 4000,
      label: app.translator.trans('ernestdefoe-stepwise.admin.settings.photo_max_px_label'),
      help: app.translator.trans('ernestdefoe-stepwise.admin.settings.photo_max_px_help'),
    }))
    .permission(
      () => ({
        icon: 'fas fa-camera',
        label: app.translator.trans('ernestdefoe-stepwise.admin.permissions.upload_photos'),
        permission: 'ernestdefoe-stepwise.uploadPhotos',
      }),
      'start'
    ),
];
