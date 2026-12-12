/**
 * KeyTransact for WooCommerce — Cart & Checkout Blocks payment-method.
 *
 * Registers the KeyTransact gateway with the Blocks checkout registry so it
 * renders in the new block-based checkout UI. The actual card tokenization
 * happens inside the KeyTransact-hosted iframe loaded from the configured
 * js_url. We mount that iframe into a container inside the block, read the
 * resulting opaque token at place-order time, and hand it back to WooCommerce
 * through the paymentResult.meta.paymentMethodData bag.
 */
( function ( wp, wc ) {
  if ( ! wp || ! wc || ! wc.wcBlocksRegistry ) return;

  var registerPaymentMethod = wc.wcBlocksRegistry.registerPaymentMethod;
  var createElement = wp.element.createElement;
  var useEffect = wp.element.useEffect;
  var useRef = wp.element.useRef;
  var useState = wp.element.useState;
  var decodeEntities = wp.htmlEntities.decodeEntities;

  var settings = ( window.wc && window.wc.wcSettings && window.wc.wcSettings.getSetting )
    ? window.wc.wcSettings.getSetting( 'keytransact_data', {} )
    : {};

  var title = decodeEntities( settings.title || 'Credit / Debit Card' );
  var description = decodeEntities( settings.description || 'Pay securely with your card.' );

  function ensureSdkLoaded() {
    if ( window.KeyTransact ) return Promise.resolve();
    if ( ! settings.js_url ) return Promise.reject( new Error( 'KeyTransact SDK URL missing' ) );
    return new Promise( function ( resolve, reject ) {
      var s = document.createElement( 'script' );
      s.src = settings.js_url;
      s.async = true;
      s.onload = function () { resolve(); };
      s.onerror = function () { reject( new Error( 'Could not load KeyTransact SDK' ) ); };
      document.head.appendChild( s );
    } );
  }

  function KeyTransactBlockContent( props ) {
    var mountRef = useRef( null );
    var cardRef = useRef( null );
    var tokenRef = useRef( '' );
    var errState = useState( '' );
    var err = errState[ 0 ];
    var setErr = errState[ 1 ];

    useEffect( function () {
      var cancelled = false;
      ensureSdkLoaded().then( function () {
        if ( cancelled || ! mountRef.current || ! window.KeyTransact ) return;
        var kt = window.KeyTransact( settings.pub_key, { apiUrl: settings.api_url } );
        var element = kt.elements().create( 'card' );
        element.mount( mountRef.current ).then( function () {
          cardRef.current = { kt: kt, element: element };
        } ).catch( function ( e ) {
          setErr( ( e && e.message ) || 'Could not load card form.' );
        } );
      } ).catch( function ( e ) {
        setErr( ( e && e.message ) || 'Could not load card form.' );
      } );
      return function () { cancelled = true; };
    }, [] );

    useEffect( function () {
      var unsub = props.eventRegistration.onPaymentSetup( function () {
        if ( ! cardRef.current || ! cardRef.current.kt || ! cardRef.current.element ) {
          return { type: 'error', message: 'Card form is still loading — please try again.' };
        }
        return cardRef.current.kt.createPaymentMethod( cardRef.current.element )
          .then( function ( result ) {
            if ( result && result.error ) {
              return { type: 'error', message: result.error.message || 'Payment failed.' };
            }
            var tokenValue = ( result && result.token && result.token.id ) || ( result && result.token );
            if ( ! tokenValue ) {
              return { type: 'error', message: 'Could not tokenize card.' };
            }
            tokenRef.current = tokenValue;
            return {
              type: 'success',
              meta: {
                paymentMethodData: {
                  keytransact_wc_token: tokenValue,
                },
              },
            };
          } )
          .catch( function ( e ) {
            return { type: 'error', message: ( e && e.message ) || 'Payment error.' };
          } );
      } );
      return unsub;
    }, [ props.eventRegistration ] );

    return createElement(
      'div',
      { className: 'keytransact-wc-block' },
      createElement( 'p', null, description ),
      createElement( 'div', { ref: mountRef, id: 'keytransact-wc-block-card' } ),
      err
        ? createElement( 'div', { style: { color: '#e05252', marginTop: 8, fontSize: 13 } }, err )
        : null
    );
  }

  function KeyTransactLabel() {
    return createElement( 'span', null, title );
  }

  registerPaymentMethod( {
    name: 'keytransact',
    label: createElement( KeyTransactLabel ),
    content: createElement( KeyTransactBlockContent ),
    edit: createElement( KeyTransactBlockContent ),
    canMakePayment: function () { return true; },
    ariaLabel: title,
    supports: {
      features: settings.supports || [ 'products', 'refunds', 'tokenization' ],
    },
  } );
} )( window.wp, window.wc );
