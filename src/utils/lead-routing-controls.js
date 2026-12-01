/**
 * Lead routing inspector panel (channel + tags) for blocks that send Rechat leads.
 * Same data sources as the Leads Form block: /brands/{id}/leads/channels and /contacts/tags.
 */
const { PanelBody, SelectControl, TextControl, TextareaControl, ToggleControl } = wp.components;
import { useEffect, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';

const RECHAT_API_BASE_URL = 'https://api.rechat.com';

/** Shared across blocks on the page so channels/tags load once. */
let routingPromise = null;

function loadRouting() {
    if (routingPromise) {
        return routingPromise;
    }
    routingPromise = (async () => {
        const login = await apiFetch({ path: '/wp/v2/check_logged_in' }).catch(() => null);
        if (!login || login.status !== 'success') {
            return { channels: [], tags: [], error: 'Log in to load lead channels and tags.' };
        }
        const options = await apiFetch({ path: '/wp/v2/options' }).catch(() => ({}));
        const brandId = options.rch_rechat_brand_id;
        const token = options.rch_rechat_access_token;
        if (!brandId || !token) {
            return { channels: [], tags: [], error: 'Rechat is not connected (Rechat → Connect).' };
        }
        const headers = { Authorization: `Bearer ${token}` };
        const [channels, tags] = await Promise.all([
            fetch(`${RECHAT_API_BASE_URL}/brands/${brandId}/leads/channels`, { headers })
                .then((r) => r.json())
                .then((d) => (Array.isArray(d?.data) ? d.data : []).map((c) => ({ label: c.name || 'Unnamed', value: c.id })))
                .catch(() => []),
            fetch(`${RECHAT_API_BASE_URL}/contacts/tags`, { headers: { ...headers, 'X-RECHAT-BRAND': brandId } })
                .then((r) => r.json())
                .then((d) => (Array.isArray(d?.data) ? d.data : []).map((t) => t.tag).filter(Boolean))
                .catch(() => []),
        ]);
        return { channels, tags, error: '' };
    })();
    return routingPromise;
}

export function LeadRoutingPanel({ attributes, setAttributes, initialOpen = false }) {
    const {
        ctaEnabled,
        ctaHeading,
        ctaText,
        ctaButtonText,
        formTitle,
        submitButtonText,
        leadChannel,
        selectedTagsFrom = [],
        leadSource,
        phoneRequired,
        askTimeline,
        consentText,
        privacyPolicyUrl,
    } = attributes;

    const [data, setData] = useState({ channels: null, tags: null, error: '' });

    useEffect(() => {
        let alive = true;
        loadRouting().then((res) => alive && setData(res));
        return () => {
            alive = false;
        };
    }, []);

    const channelOptions = data.channels === null
        ? [{ label: 'Loading channels…', value: '' }]
        : [{ label: 'Site default (Rechat → General)', value: '' }, ...data.channels];

    const toggleTag = (tag) => {
        const next = selectedTagsFrom.includes(tag)
            ? selectedTagsFrom.filter((t) => t !== tag)
            : [...selectedTagsFrom, tag];
        setAttributes({ selectedTagsFrom: next });
    };

    // Keep tags saved earlier visible even if they were removed in Rechat.
    const tagList = Array.from(new Set([...(data.tags || []), ...selectedTagsFrom]));

    return (
        <PanelBody title="Lead popup (Rechat)" initialOpen={initialOpen}>
            <ToggleControl
                label="Show lead button"
                checked={!!ctaEnabled}
                onChange={(v) => setAttributes({ ctaEnabled: v })}
            />
            {ctaEnabled && (
                <>
                    {data.error && <p style={{ color: '#b32d2e', fontSize: '12px' }}>{data.error}</p>}
                    <SelectControl
                        label="Lead channel"
                        value={leadChannel}
                        options={channelOptions}
                        onChange={(value) => {
                            const match = (data.channels || []).find((o) => String(o.value) === String(value));
                            setAttributes({ leadChannel: value, leadChannelName: match ? match.label : '' });
                        }}
                        help="Leads from this tool go to this channel."
                    />
                    <fieldset style={{ marginBottom: '16px' }}>
                        <legend style={{ fontSize: '11px', fontWeight: 500, textTransform: 'uppercase', marginBottom: '8px' }}>Tags</legend>
                        <div style={{ maxHeight: '180px', overflowY: 'auto' }}>
                            {data.tags === null && <p>Loading tags…</p>}
                            {data.tags !== null && tagList.length === 0 && <p style={{ color: '#757575' }}>No tags in Rechat yet.</p>}
                            {tagList.map((tag) => (
                                <label key={tag} style={{ display: 'block', marginBottom: '6px' }}>
                                    <input
                                        type="checkbox"
                                        checked={selectedTagsFrom.includes(tag)}
                                        onChange={() => toggleTag(tag)}
                                        style={{ marginRight: '6px' }}
                                    />
                                    {tag}
                                </label>
                            ))}
                        </div>
                        <p style={{ color: '#757575', fontSize: '12px' }}>None selected = the site default tags.</p>
                    </fieldset>
                    <TextControl label="Lead source" value={leadSource} onChange={(v) => setAttributes({ leadSource: v })} />
                    <TextControl label="Button heading" value={ctaHeading} onChange={(v) => setAttributes({ ctaHeading: v })} />
                    <TextareaControl label="Button text above" value={ctaText} onChange={(v) => setAttributes({ ctaText: v })} />
                    <TextControl label="Button label" value={ctaButtonText} onChange={(v) => setAttributes({ ctaButtonText: v })} />
                    <TextControl label="Popup title" value={formTitle} onChange={(v) => setAttributes({ formTitle: v })} />
                    <TextControl label="Submit button" value={submitButtonText} onChange={(v) => setAttributes({ submitButtonText: v })} />
                    <ToggleControl
                        label='Ask "When are you hoping to buy?"'
                        help="Optional question in the popup; the answer is saved in the lead note."
                        checked={!!askTimeline}
                        onChange={(v) => setAttributes({ askTimeline: v })}
                    />
                    <ToggleControl
                        label="Phone number is required"
                        help="Off = optional phone (SMS / A2P 10DLC rules do not allow a forced phone without a separate opt-in)."
                        checked={!!phoneRequired}
                        onChange={(v) => setAttributes({ phoneRequired: v })}
                    />
                    <TextareaControl
                        label="Consent text (opt-in disclaimer)"
                        value={consentText}
                        onChange={(v) => setAttributes({ consentText: v })}
                    />
                    <TextControl
                        label="Privacy Policy URL"
                        help="Empty = the site's Privacy Policy page."
                        value={privacyPolicyUrl}
                        onChange={(v) => setAttributes({ privacyPolicyUrl: v })}
                    />
                </>
            )}
        </PanelBody>
    );
}

/** Attributes every lead-enabled mortgage block shares (keep in sync with PHP schema). */
export function leadRoutingAttributes(defaults) {
    return {
        ctaEnabled: { type: 'boolean', default: true },
        ctaHeading: { type: 'string', default: defaults.ctaHeading },
        ctaText: { type: 'string', default: defaults.ctaText },
        ctaButtonText: { type: 'string', default: defaults.ctaButtonText },
        formTitle: { type: 'string', default: defaults.formTitle || defaults.ctaHeading },
        submitButtonText: { type: 'string', default: defaults.submitButtonText || 'Send' },
        askTimeline: { type: 'boolean', default: true },
        leadChannel: { type: 'string', default: '' },
        leadChannelName: { type: 'string', default: '' },
        selectedTagsFrom: { type: 'array', default: [] },
        leadSource: { type: 'string', default: defaults.leadSource },
        phoneRequired: { type: 'boolean', default: false },
        consentText: { type: 'string', default: '' },
        privacyPolicyUrl: { type: 'string', default: '' },
    };
}
