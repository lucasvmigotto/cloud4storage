// Cloud for Storage — provider switcher logic.

import { updateTierNativeLabels } from "./tier_selector";

/**
 * Toggle the credential panels and refresh tier labels when the active
 * provider radio changes.
 */
export function initProviderSwitcher(): void {
    const radios = document.querySelectorAll<HTMLInputElement>(
        'input[name="active_provider"]',
    );

    const apply = (provider: string): void => {
        document.querySelectorAll<HTMLElement>(".cs-provider-card").forEach((card) => {
            card.classList.toggle(
                "cs-provider-card--active",
                card.getAttribute("data-provider-card") === provider,
            );
        });

        document.querySelectorAll<HTMLElement>(".cs-provider-section").forEach((section) => {
            section.classList.toggle(
                "cs-hidden",
                section.getAttribute("data-provider") !== provider,
            );
        });

        updateTierNativeLabels(provider);
    };

    radios.forEach((radio) => {
        radio.addEventListener("change", () => apply(radio.value));
    });
}
