((wp) => {
  'use strict';
  const { registerBlockType } = wp.blocks;
  const { useEffect, useMemo, useRef, useState } = wp.element;
  const { InspectorControls, useBlockProps } = wp.blockEditor;
  const { PanelBody, Placeholder, SelectControl, Button, Spinner, Notice, Disabled } = wp.components;
  const { __ } = wp.i18n;
  const apiFetch = wp.apiFetch;
  const el = wp.element.createElement;

  // Renders the saved visualization with the same public runtime the site uses.
  // The preview is wrapped in <Disabled> so clicks select the block instead of
  // opening graph modals or paging the chart inside the editor.
  function Preview({ id }) {
    const ref = useRef(null);
    const [state, setState] = useState({ loading: true, error: '' });

    useEffect(() => {
      let cancelled = false;
      setState({ loading: true, error: '' });
      apiFetch({ path: `/viswiz/v2/visualizations/${id}` })
        .then((spec) => {
          if (cancelled || !ref.current) return;
          if (!window.VisWiz?.render) throw new Error(__('The public visualization renderer is unavailable.', 'viswiz'));
          // No full-screen control in the editor: it is not usable here and would leave a
          // document-level listener behind after the block is removed.
          window.VisWiz.render(ref.current, { ...spec, settings: { ...(spec.settings || {}), full_screen: false } });
          try { window.VisWizGraphRuntime?.refresh?.(ref.current); } catch (_) { /* Optional graph enhancements. */ }
          setState({ loading: false, error: '' });
        })
        .catch((err) => {
          if (cancelled) return;
          if (ref.current) ref.current.replaceChildren();
          setState({ loading: false, error: err?.message || __('Could not load visualization.', 'viswiz') });
        });
      return () => { cancelled = true; };
    }, [id]);

    return el('div', { className: 'viswiz-block-preview' },
      state.loading ? el('div', { className: 'viswiz-block-preview-loading' }, el(Spinner)) : null,
      state.error ? el(Notice, { status: 'error', isDismissible: false }, state.error) : null,
      el(Disabled, null, el('div', { className: 'viswiz-visualization', 'data-viswiz-block-preview': String(id), ref }))
    );
  }

  registerBlockType('viswiz/visualization', {
    edit: ({ attributes, setAttributes }) => {
      const blockProps = useBlockProps();
      const [items, setItems] = useState([]);
      const [loading, setLoading] = useState(true);
      const [error, setError] = useState('');
      useEffect(() => {
        apiFetch({ path: '/viswiz/v2/visualizations' })
          .then((data) => setItems(Array.isArray(data) ? data : []))
          .catch((err) => setError(err?.message || __('Could not load visualizations.', 'viswiz')))
          .finally(() => setLoading(false));
      }, []);
      const options = useMemo(() => [
        { label: __('Select visualization', 'viswiz'), value: 0 },
        ...items.map((item) => ({ label: `${item.title || `#${item.id}`} — ${item.renderer}`, value: item.id })),
      ], [items]);
      const id = Number(attributes.visualizationId) || 0;
      const selected = items.find((item) => Number(item.id) === id);
      const picker = (label) => el(SelectControl, {
        label,
        value: id,
        options,
        onChange: (value) => setAttributes({ visualizationId: Number(value) || 0 }),
        __nextHasNoMarginBottom: true,
      });

      return el('div', blockProps,
        el(InspectorControls, null,
          el(PanelBody, { title: __('Visualization', 'viswiz'), initialOpen: true },
            loading ? el(Spinner) : picker(__('Saved visualization', 'viswiz')),
            selected?.editUrl ? el(Button, { href: selected.editUrl, target: '_blank', variant: 'secondary' }, __('Edit visualization', 'viswiz')) : null,
            selected?.status && selected.status !== 'publish'
              ? el('p', { className: 'description' }, __('This visualization is not published, so visitors will not see it.', 'viswiz'))
              : null
          )
        ),
        error ? el(Notice, { status: 'error', isDismissible: false }, error) : null,
        id
          ? el(Preview, { id })
          : el(Placeholder, { icon: 'chart-area', label: __('VisWiz Visualization', 'viswiz'), instructions: __('Choose a saved visualization to embed.', 'viswiz') },
              loading ? el(Spinner) : picker(__('Saved visualization', 'viswiz'))
            )
      );
    },
    save: () => null,
  });
})(window.wp);
