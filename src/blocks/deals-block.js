const { registerBlockType } = wp.blocks;
const { InspectorControls, useBlockProps } = wp.blockEditor || wp.editor;
const { PanelBody, TextControl, TextareaControl, SelectControl, Placeholder } = wp.components;

const DEFAULT_SIGNIN_TEXT =
    'Sign in to see your deals and download the documents your agent shared with you.';

registerBlockType('rch-rechat-plugin/deals-block', {
    title: 'Client Deals',
    description: 'Signed-in clients see their deals and download the documents their agent shared with them.',
    icon: 'portfolio',
    category: 'widgets',
    supports: { multiple: false },
    attributes: {
        title: { type: 'string', default: '' },
        signinText: { type: 'string', default: '' },
        emptyMessage: { type: 'string', default: '' },
        colorMode: { type: 'string', default: '' },
    },
    edit({ attributes, setAttributes }) {
        const { title, signinText, emptyMessage, colorMode } = attributes;
        const blockProps = useBlockProps();

        return (
            <>
                <InspectorControls>
                    <PanelBody title="Client Deals Settings">
                        <TextControl
                            label="Title (optional heading)"
                            value={title}
                            onChange={(value) => setAttributes({ title: value })}
                        />
                        <TextareaControl
                            label="Text for signed-out visitors"
                            placeholder={DEFAULT_SIGNIN_TEXT}
                            value={signinText}
                            onChange={(value) => setAttributes({ signinText: value })}
                        />
                        <TextControl
                            label="Message when the client has no deals"
                            placeholder="No deals yet"
                            value={emptyMessage}
                            onChange={(value) => setAttributes({ emptyMessage: value })}
                        />
                        <SelectControl
                            label="Color mode"
                            value={colorMode}
                            options={[
                                { label: 'Site default', value: '' },
                                { label: 'Light', value: 'light' },
                                { label: 'Dark', value: 'dark' },
                            ]}
                            onChange={(value) => setAttributes({ colorMode: value })}
                        />
                    </PanelBody>
                </InspectorControls>
                <div {...blockProps}>
                    <Placeholder
                        icon="portfolio"
                        label={title || 'Client Deals'}
                        instructions={signinText || DEFAULT_SIGNIN_TEXT}
                    >
                        <p style={{ margin: 0 }}>
                            Visitors see this text with a Sign in button. After signing in they see their own deals.
                        </p>
                    </Placeholder>
                </div>
            </>
        );
    },
    save() {
        return null;
    },
});
