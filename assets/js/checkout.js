/**
 * KeyTransact for WooCommerce — classic (shortcode) checkout frontend.
 *
 * Uses the KeyTransact SDK's processor-agnostic kt.elements() wrapper.
 * Routing to the merchant's underlying processor happens server-side; this
 * file is identical for every KeyTransact merchant.
 *
 * Flow:
 *   1. On `updated_checkout` (and on initial load), if the KeyTransact gateway
 *      is selected, mount the card element into #keytransact-card-number.
 *   2. On WC's `checkout_place_order_keytransact` event, call
 *      kt.createPaymentMethod(card). On success, write the opaque token into
 *      <input name="keytransact_wc_token"> and let WC submit the form. On
 *      failure, show the error in #keytransact-errors and abort the submit.
 */
jQuery(function ($) {
  if (typeof KeyTransact === 'undefined' || typeof keytransact_wc_params === 'undefined') return;

  var params = keytransact_wc_params;

  var dualPricing = params.dual_pricing
    ? {
        surchargeBps: parseInt(params.surcharge_bps, 10) || 0,
        surchargeLabel: params.surcharge_label || 'Card processing fee',
      }
    : null;

  var kt = KeyTransact(params.pub_key, {
    apiUrl: params.api_url,
    dualPricing: dualPricing,
  });

  var card = null;
  var mounting = false;

  function ensureMounted() {
    if (card || mounting) return;
    var $container = $('#keytransact-card-number');
    if (!$container.length) return;

    $('#keytransact-card-expiry, #keytransact-card-cvv').hide();
    $container.empty();

    mounting = true;
    var element = kt.elements({
      appearance: {
        variables: {
          colorPrimary: '#1B6B3A',
          fontFamily: 'inherit',
          fontSizeBase: '15px',
        },
      },
    }).create('card');

    element.mount('#keytransact-card-number').then(function () {
      card = element;
      mounting = false;
    }).catch(function (err) {
      mounting = false;
      $('#keytransact-errors').text((err && err.message) || 'Could not load card form. Please refresh.');
    });
  }

  function isKtSelected() {
    return $('input[name="payment_method"]:checked').val() === 'keytransact';
  }

  function maybeMount() {
    if (isKtSelected()) ensureMounted();
  }

  maybeMount();

  $(document.body).on('updated_checkout', function () {
    maybeMount();
  });

  $(document.body).on('change', 'input[name="payment_method"]', function () {
    maybeMount();
  });

  $('form.woocommerce-checkout').on('checkout_place_order_keytransact', function () {
    var deferred = $.Deferred();
    $('#keytransact-errors').text('');

    if (!card) {
      $('#keytransact-errors').text('Card form is still loading — please try again in a moment.');
      deferred.reject();
      return deferred.promise();
    }

    var billingDetails = {
      name: ($('#billing_first_name').val() || '') + ' ' + ($('#billing_last_name').val() || ''),
      email: $('#billing_email').val() || '',
      phone: $('#billing_phone').val() || '',
      address: {
        line1: $('#billing_address_1').val() || '',
        line2: $('#billing_address_2').val() || '',
        city:  $('#billing_city').val() || '',
        state: $('#billing_state').val() || '',
        postal_code: $('#billing_postcode').val() || '',
        country: $('#billing_country').val() || '',
      },
    };

    kt.createPaymentMethod(card, { billingDetails: billingDetails }).then(function (result) {
      if (result && result.error) {
        $('#keytransact-errors').text(result.error.message || 'Payment failed.');
        deferred.reject();
        return;
      }
      var tokenValue = (result && result.token && result.token.id) || result.token;
      if (!tokenValue) {
        $('#keytransact-errors').text('Could not tokenize card.');
        deferred.reject();
        return;
      }
      $('#keytransact_wc_token').val(tokenValue);
      deferred.resolve();
    }).catch(function (err) {
      $('#keytransact-errors').text((err && err.message) || 'Payment error.');
      deferred.reject();
    });

    return deferred.promise();
  });
});
