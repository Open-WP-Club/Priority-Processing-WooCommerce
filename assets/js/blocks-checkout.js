/**
 * WooCommerce Blocks Checkout Integration
 * Adds priority processing checkbox to WooCommerce Checkout Block
 */
(function() {
  'use strict';

  // Wait for WooCommerce Blocks to be ready (max 20 attempts = ~10 s)
  const initializeWhenReady = (attempts = 0) => {
    // WooCommerce ships its own CheckboxControl, so the heavy wp-components bundle is not needed.
    const { ExperimentalOrderMeta, CheckboxControl, extensionCartUpdate } = window.wc?.blocksCheckout || {};
    const { registerPlugin } = window.wp?.plugins || {};
    const { createElement, useState, useEffect } = window.wp?.element || {};

    if (!ExperimentalOrderMeta || !CheckboxControl || !extensionCartUpdate || !registerPlugin || !createElement) {
      if (attempts >= 20) {
        console.warn('WPP: Blocks dependencies did not load after 10 seconds — aborting.');
        return;
      }
      setTimeout(() => initializeWhenReady(attempts + 1), 500);
      return;
    }

    // Translated by the server (wppBlocksData.i18n); English fallbacks keep the block working without it.
    const i18n = Object.assign({
      updateError: 'Unable to update priority processing. Please try again.',
      addedToShipping: '(+%s added to shipping)',
      free: '(Free)'
    }, (typeof wppBlocksData !== 'undefined' && wppBlocksData.i18n) || {});

    /**
     * Priority Processing Block Component
     */
    const PriorityProcessingBlock = ({ cart, extensions }) => {
      const priorityData = extensions?.['wpp-priority'] || {};
      const [isChecked, setIsChecked] = useState(priorityData.is_active || false);
      const [isProcessing, setIsProcessing] = useState(false);

      // Update checkbox state when cart data changes
      useEffect(() => {
        if (priorityData.is_active !== undefined) {
          setIsChecked(priorityData.is_active);
        }
      }, [priorityData.is_active]);

      const [countdown, setCountdown] = useState('');
      const cutoffTs = priorityData.cutoff_ts || 0;

      // Live countdown for the same-day cutoff notice
      useEffect(() => {
        if (!cutoffTs) {
          setCountdown('');
          return undefined;
        }
        const tick = () => {
          const remaining = Math.floor((cutoffTs - Date.now()) / 1000);
          if (remaining <= 0) {
            setCountdown('');
            return false;
          }
          const h = Math.floor(remaining / 3600);
          const m = Math.floor((remaining % 3600) / 60);
          const sec = remaining % 60;
          setCountdown('(' + (h > 0 ? h + 'h ' : '') + m + 'm ' + sec + 's)');
          return true;
        };
        if (!tick()) return undefined;
        const id = setInterval(() => { if (!tick()) clearInterval(id); }, 1000);
        return () => clearInterval(id);
      }, [cutoffTs]);

      // Don't render if not enabled or user doesn't have access
      if (!priorityData.enabled) {
        if (priorityData.limit_reached && priorityData.limit_message) {
          return createElement('div', { className: 'wpp-limit-notice' }, priorityData.limit_message);
        }
        if (priorityData.excluded_message) {
          return createElement('div', { className: 'wpp-limit-notice wpp-excluded-notice' }, priorityData.excluded_message);
        }
        return null;
      }

      // 0 is a valid amount (free priority), so only fall back when the value is missing.
      const feeAmount = typeof priorityData.fee_amount === 'number' ? priorityData.fee_amount : 5.00;
      const priceText = priorityData.fee_is_free ? i18n.free : null;
      const sectionTitle = priorityData.section_title || 'Express Options';
      const checkboxLabel = priorityData.checkbox_label || 'Priority processing + Express shipping';
      const description = priorityData.description || 'Your order will be processed with priority and shipped via express delivery';

      const showError = () => {
        const notices = window.wp?.data?.dispatch?.('core/notices');
        if (notices && typeof notices.createErrorNotice === 'function') {
          notices.createErrorNotice(i18n.updateError, { type: 'snackbar', isDismissible: true });
        }
      };

      /**
       * Send the change through the Store API (wpp-priority update callback).
       * The returned cart is merged into the store, so the totals refresh while the
       * address fields the shopper already typed are kept; invalidating the whole
       * cart store used to reload the form from the server and wipe them.
       */
      const handleChange = (checked) => {
        setIsChecked(checked);
        setIsProcessing(true);

        extensionCartUpdate({
          namespace: 'wpp-priority',
          data: { priority_enabled: checked }
        })
          .then(() => {
            // The server may refuse (e.g. sold out meanwhile): mirror its answer.
            const cart = window.wp?.data?.select?.('wc/store/cart')?.getCartData?.();
            const active = cart?.extensions?.['wpp-priority']?.is_active;
            if (typeof active === 'boolean') {
              setIsChecked(active);
            }
          })
          .catch((error) => {
            console.error('WPP: Error updating priority processing:', error);
            setIsChecked(!checked); // Revert on error
            showError();
          })
          .finally(() => {
            setIsProcessing(false);
          });
      };

      // Format price for display
      const formattedPrice = new Intl.NumberFormat(undefined, {
        style: 'currency',
        currency: cart?.cartTotals?.currency_code || 'USD'
      }).format(feeAmount);

      return createElement(
        'div',
        {
          className: 'wpp-priority-section',
          style: {
            background: '#f8f9fa',
            border: '2px solid #dee2e6',
            borderRadius: '6px',
            padding: '20px',
            margin: '20px 0'
          }
        },
        createElement(
          'h3',
          {
            style: {
              margin: '0 0 15px 0',
              color: '#495057',
              fontSize: '16px',
              fontWeight: '600'
            }
          },
          '⚡ ' + sectionTitle
        ),
        createElement(
          'div',
          { className: 'wpp-priority-field-wrapper' },
          createElement(CheckboxControl, {
            label: createElement(
              'span',
              { style: { display: 'flex', flexDirection: 'column', gap: '5px' } },
              createElement(
                'strong',
                { style: { color: '#28a745', fontWeight: '600', fontSize: '14px' } },
                checkboxLabel,
                createElement(
                  'span',
                  { style: { color: '#dc3545', fontWeight: '600', marginLeft: '5px' } },
                  priceText || i18n.addedToShipping.replace('%s', formattedPrice)
                )
              ),
              description && createElement(
                'small',
                { style: { color: '#6c757d', fontSize: '13px', lineHeight: '1.4' } },
                description
              ),
              priorityData.free_hint && createElement(
                'small',
                { className: 'wpp-free-hint', style: { color: '#0f5132', fontSize: '13px' } },
                priorityData.free_hint
              ),
              priorityData.dispatch_message && createElement(
                'small',
                { className: 'wpp-dispatch-date', style: { color: '#495057', fontSize: '13px' } },
                '📦 ' + priorityData.dispatch_message
              )
            ),
            checked: isChecked,
            onChange: handleChange,
            disabled: isProcessing
          })
        ),
        priorityData.cutoff_message && createElement(
          'div',
          {
            className: 'wpp-cutoff-notice',
            style: {
              marginTop: '10px', fontSize: '12px', color: '#856404', background: '#fff3cd',
              border: '1px solid #ffd966', borderRadius: '4px', padding: '5px 10px', display: 'inline-block'
            }
          },
          '⏱ ' + priorityData.cutoff_message + (countdown ? ' ' + countdown : '')
        )
      );
    };

    /**
     * Render through the order summary slot. Checkout inner blocks registered with
     * registerCheckoutBlock() only render when saved in the Checkout page content,
     * which merchants could not do, so the option never appeared there.
     */
    try {
      registerPlugin('wpp-priority-processing', {
        scope: 'woocommerce-checkout',
        render: () => createElement(ExperimentalOrderMeta, null, createElement(PriorityProcessingBlock))
      });
    } catch (error) {
      console.error('WPP: Error registering blocks checkout integration:', error);
    }
  };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => initializeWhenReady(0));
  } else {
    initializeWhenReady(0);
  }
})();
