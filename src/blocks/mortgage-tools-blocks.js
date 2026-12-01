/**
 * Mortgage tools blocks: Mortgage Calculator, Affordability Calculator, Mortgage Rates.
 * Rendered in PHP (includes/mortgage-tools/); attribute schema must match
 * rch_mortgage_tool_attribute_schema().
 */
const { registerBlockType } = wp.blocks;
const { InspectorControls } = wp.blockEditor || wp.editor;
const { PanelBody, SelectControl, TextControl, TextareaControl, ToggleControl } = wp.components;
import ServerSideRender from '@wordpress/server-side-render';
import { LeadRoutingPanel, leadRoutingAttributes } from '../utils/lead-routing-controls';

const TERM_OPTIONS = [
    { label: '30 years', value: '30' },
    { label: '20 years', value: '20' },
    { label: '15 years', value: '15' },
    { label: '10 years', value: '10' },
];

const commonAttributes = (title) => ({
    title: { type: 'string', default: title },
    intro: { type: 'string', default: '' },
    anchor: { type: 'string', default: '' },
});

const loanAttributes = {
    loanTerm: { type: 'number', default: 30 },
    interestRate: { type: 'string', default: '' },
    propertyTaxRate: { type: 'number', default: 1.1 },
    insuranceRate: { type: 'number', default: 0.35 },
    pmiRate: { type: 'number', default: 0.5 },
    hoa: { type: 'number', default: 0 },
};

const numberControl = (label, value, onChange, help) => (
    <TextControl
        label={label}
        type="number"
        step="any"
        value={value === undefined || value === null ? '' : String(value)}
        onChange={(v) => onChange(v === '' ? 0 : Number(v))}
        help={help}
    />
);

function HeadPanel({ attributes, setAttributes }) {
    return (
        <PanelBody title="Heading" initialOpen={true}>
            <TextControl label="Title" value={attributes.title} onChange={(v) => setAttributes({ title: v })} />
            <TextareaControl label="Intro" value={attributes.intro} onChange={(v) => setAttributes({ intro: v })} />
            <TextControl
                label="Section ID (anchor)"
                help="For jump links, e.g. calculator."
                value={attributes.anchor}
                onChange={(v) => setAttributes({ anchor: v })}
            />
        </PanelBody>
    );
}

function LoanPanel({ attributes, setAttributes }) {
    return (
        <>
            <SelectControl
                label="Loan term"
                value={String(attributes.loanTerm)}
                options={TERM_OPTIONS}
                onChange={(v) => setAttributes({ loanTerm: Number(v) })}
            />
            <TextControl
                label="Interest rate (%)"
                value={attributes.interestRate}
                onChange={(v) => setAttributes({ interestRate: v })}
                help="Empty = this week's Freddie Mac national average."
            />
            {numberControl('Property tax (% of price per year)', attributes.propertyTaxRate, (v) => setAttributes({ propertyTaxRate: v }))}
            {numberControl('Homeowners insurance (% of price per year)', attributes.insuranceRate, (v) => setAttributes({ insuranceRate: v }))}
            {numberControl('PMI (% of loan per year)', attributes.pmiRate, (v) => setAttributes({ pmiRate: v }), 'Used when the down payment is under 20%.')}
            {numberControl('HOA ($ per month)', attributes.hoa, (v) => setAttributes({ hoa: v }))}
        </>
    );
}

function makeEdit(name, renderPanels, renderMorePanels) {
    return function Edit({ attributes, setAttributes }) {
        return (
            <>
                <InspectorControls>
                    <HeadPanel attributes={attributes} setAttributes={setAttributes} />
                    {renderPanels(attributes, setAttributes)}
                    {renderMorePanels ? renderMorePanels(attributes, setAttributes) : null}
                    <LeadRoutingPanel attributes={attributes} setAttributes={setAttributes} />
                </InspectorControls>
                <ServerSideRender block={name} attributes={attributes} />
            </>
        );
    };
}

registerBlockType('rch-rechat-plugin/mortgage-calculator', {
    title: 'Mortgage Calculator',
    description: 'Monthly payment with taxes, insurance, PMI and HOA, plus an amortization schedule and a Rechat lead popup.',
    icon: 'calculator',
    category: 'widgets',
    keywords: ['mortgage', 'payment', 'calculator', 'rechat'],
    supports: { align: ['wide', 'full'], className: true },
    attributes: {
        ...commonAttributes('Mortgage calculator'),
        homePrice: { type: 'number', default: 450000 },
        downPaymentPercent: { type: 'number', default: 20 },
        showAmortization: { type: 'boolean', default: true },
        emailEstimate: { type: 'boolean', default: true },
        ...loanAttributes,
        ...leadRoutingAttributes({
            leadSource: 'Mortgage Calculator',
            ctaHeading: 'Want to lower your monthly payment?',
            ctaText: 'Get your estimate by email, along with tips that could help you lower it.',
            ctaButtonText: 'Email me my estimate',
            formTitle: 'Email me my estimate',
            submitButtonText: 'Send my estimate',
        }),
    },
    edit: makeEdit('rch-rechat-plugin/mortgage-calculator', (a, set) => (
        <PanelBody title="Starting values" initialOpen={false}>
            {numberControl('Home price ($)', a.homePrice, (v) => set({ homePrice: v }))}
            {numberControl('Down payment (%)', a.downPaymentPercent, (v) => set({ downPaymentPercent: v }))}
            <LoanPanel attributes={a} setAttributes={set} />
            <ToggleControl label="Show amortization schedule" checked={!!a.showAmortization} onChange={(v) => set({ showAmortization: v })} />
            <ToggleControl
                label="Email the estimate to the visitor"
                help="The lead popup also sends the estimate and payment breakdown by email (Rechat email, from the connected Rechat account)."
                checked={!!a.emailEstimate}
                onChange={(v) => set({ emailEstimate: v })}
            />
        </PanelBody>
    )),
    save: () => null,
});

registerBlockType('rch-rechat-plugin/mortgage-affordability', {
    title: 'Affordability Calculator',
    description: 'How much house can I afford? Max price from income, debts and down payment (36% / 43% DTI) with a Rechat lead popup.',
    icon: 'money-alt',
    category: 'widgets',
    keywords: ['afford', 'mortgage', 'budget', 'rechat'],
    supports: { align: ['wide', 'full'], className: true },
    attributes: {
        ...commonAttributes('How much house can I afford?'),
        annualIncome: { type: 'number', default: 100000 },
        monthlyDebts: { type: 'number', default: 500 },
        downPayment: { type: 'number', default: 60000 },
        findButtonText: { type: 'string', default: 'Find homes in my budget' },
        listingsUrl: { type: 'string', default: '' },
        ...loanAttributes,
        ...leadRoutingAttributes({
            leadSource: 'Affordability Calculator',
            ctaHeading: 'Start shopping with confidence',
            ctaText: 'Browse homes in your budget, or let one of our agents search for you.',
            ctaButtonText: 'Help me find a home',
            formTitle: 'Let an agent find homes in your budget',
        }),
    },
    edit: makeEdit('rch-rechat-plugin/mortgage-affordability', (a, set) => (
        <PanelBody title="Starting values" initialOpen={false}>
            {numberControl('Annual income ($)', a.annualIncome, (v) => set({ annualIncome: v }))}
            {numberControl('Monthly debts ($)', a.monthlyDebts, (v) => set({ monthlyDebts: v }))}
            {numberControl('Down payment ($)', a.downPayment, (v) => set({ downPayment: v }))}
            <LoanPanel attributes={a} setAttributes={set} />
        </PanelBody>
    ), (a, set) => (
        <PanelBody title="Find homes in my budget" initialOpen={false}>
            <TextControl label="Button label" value={a.findButtonText} onChange={(v) => set({ findButtonText: v })} />
            <TextControl
                label="Active Listings page"
                help="Page with the Listing block or [listings]. The selected price is sent as the max-price filter. Empty = found automatically."
                value={a.listingsUrl}
                onChange={(v) => set({ listingsUrl: v })}
                placeholder="/active-listings/"
            />
        </PanelBody>
    )),
    save: () => null,
});

registerBlockType('rch-rechat-plugin/mortgage-rates', {
    title: 'Mortgage Rates',
    description: "This week's 30- and 15-year fixed averages (Freddie Mac PMMS) with a 52-week chart and a Rechat lead popup.",
    icon: 'chart-line',
    category: 'widgets',
    keywords: ['rates', 'mortgage', 'interest', 'rechat'],
    supports: { align: ['wide', 'full'], className: true },
    attributes: {
        ...commonAttributes('Today’s mortgage rates'),
        showChart: { type: 'boolean', default: true },
        exampleLoan: { type: 'number', default: 400000 },
        ...leadRoutingAttributes({
            leadSource: 'Mortgage Rates',
            ctaHeading: 'Questions about today’s rates?',
            ctaText: 'Our team can connect you with trusted local lenders.',
            ctaButtonText: 'Get in touch',
        }),
    },
    edit: makeEdit('rch-rechat-plugin/mortgage-rates', (a, set) => (
        <PanelBody title="Display" initialOpen={false}>
            <ToggleControl label="Show 52-week chart" checked={!!a.showChart} onChange={(v) => set({ showChart: v })} />
            {numberControl('Example loan amount for the payment column ($)', a.exampleLoan, (v) => set({ exampleLoan: v }))}
        </PanelBody>
    )),
    save: () => null,
});

/* ---------- Tabbed container ---------- */
const { InnerBlocks, useBlockProps } = wp.blockEditor || wp.editor;

const TOOL_BLOCKS = [
    'rch-rechat-plugin/mortgage-calculator',
    'rch-rechat-plugin/mortgage-affordability',
    'rch-rechat-plugin/mortgage-rates',
];

registerBlockType('rch-rechat-plugin/mortgage-tools', {
    title: 'Mortgage Tools (tabs)',
    description: 'Shows the Mortgage Calculator, Affordability Calculator and Mortgage Rates as tabs. Each tool keeps its own settings, lead channel and tags.',
    icon: 'index-card',
    category: 'widgets',
    keywords: ['mortgage', 'tabs', 'calculator', 'rates', 'rechat'],
    supports: { align: ['wide', 'full'], className: true },
    attributes: {
        defaultTab: { type: 'string', default: 'calculator' },
    },
    edit({ attributes, setAttributes }) {
        const blockProps = useBlockProps ? useBlockProps({ className: 'rch-mt-tabs-editor' }) : { className: 'rch-mt-tabs-editor' };
        return (
            <div {...blockProps}>
                <InspectorControls>
                    <PanelBody title="Tabs" initialOpen={true}>
                        <SelectControl
                            label="Open first"
                            value={attributes.defaultTab}
                            options={[
                                { label: 'Mortgage calculator', value: 'calculator' },
                                { label: 'Affordability', value: 'affordability' },
                                { label: 'Rates', value: 'rates' },
                            ]}
                            onChange={(v) => setAttributes({ defaultTab: v })}
                        />
                        <p style={{ color: '#757575', fontSize: '12px' }}>
                            On the site each tool below becomes a tab. Select a tool to edit its own settings (lead channel, tags, starting values).
                        </p>
                    </PanelBody>
                </InspectorControls>
                <p style={{ margin: '0 0 8px', fontSize: '12px', textTransform: 'uppercase', letterSpacing: '.06em', color: '#757575' }}>
                    Mortgage tools — shown as tabs on the site
                </p>
                <InnerBlocks
                    allowedBlocks={TOOL_BLOCKS}
                    template={[
                        ['rch-rechat-plugin/mortgage-calculator', { title: 'Mortgage calculator' }],
                        ['rch-rechat-plugin/mortgage-affordability', { title: 'How much can I afford?' }],
                        ['rch-rechat-plugin/mortgage-rates', { title: 'Today’s rates' }],
                    ]}
                />
            </div>
        );
    },
    save() {
        return <InnerBlocks.Content />;
    },
});
