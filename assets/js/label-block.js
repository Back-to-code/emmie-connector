// The label in the block editor: WordPress draws it on the server, and the sidebar offers its four shapes.
(function (wp) {
    var el = wp.element.createElement;
    var __ = wp.i18n.__;

    wp.blocks.registerBlockType('emmie-connector/label', {
        edit: function (props) {
            return el(
                'div',
                wp.blockEditor.useBlockProps(),
                el(
                    wp.blockEditor.InspectorControls,
                    null,
                    el(
                        wp.components.PanelBody,
                        { title: __('Shape', 'emmie-connector') },
                        el(wp.components.SelectControl, {
                            label: __('Shape', 'emmie-connector'),
                            value: props.attributes.vorm,
                            options: [
                                { value: 'liggend', label: __('Horizontal', 'emmie-connector') },
                                { value: 'liggend-donker', label: __('Dark', 'emmie-connector') },
                                { value: 'zegel', label: __('Seal', 'emmie-connector') },
                                { value: 'tekstregel', label: __('Line of text', 'emmie-connector') },
                            ],
                            onChange: function (vorm) {
                                props.setAttributes({ vorm: vorm });
                            },
                            __nextHasNoMarginBottom: true,
                        })
                    )
                ),
                // The link must not open while someone edits the page.
                el(
                    'div',
                    { style: { pointerEvents: 'none' } },
                    el(wp.serverSideRender, { block: 'emmie-connector/label', attributes: props.attributes })
                )
            );
        },
        save: function () {
            return null;
        },
    });
})(window.wp);
