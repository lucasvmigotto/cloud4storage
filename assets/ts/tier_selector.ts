// Cloud for Storage — tier selector logic.

export interface Cloud4StorageConfig {
    tiers: Record<string, Record<string, string>>;
    active_provider: string;
    storage_tier: string;
    base_url?: string;
}

declare global {
    interface Window {
        __CLOUD4STORAGE_CONFIG__?: Cloud4StorageConfig;
    }
}

function getConfig(): Cloud4StorageConfig {
    return (
        window.__CLOUD4STORAGE_CONFIG__ ?? {
            tiers: {},
            active_provider: "aws",
            storage_tier: "hot",
        }
    );
}

/**
 * Refresh the native tier labels for the active provider.
 */
export function updateTierNativeLabels(provider: string): void {
    const config = getConfig();
    const labels = config.tiers[provider] ?? {};

    document.querySelectorAll<HTMLElement>(".cs-tier-btn").forEach((btn) => {
        const tier = btn.getAttribute("data-tier");
        const native = tier ? (labels[tier] ?? "") : "";
        btn.setAttribute("data-tier-native", native);
    });
}

/**
 * Bind the Hot / Cold / Ice picker buttons.
 */
export function initTierSelector(): void {
    const config = getConfig();
    const input = document.getElementById("cs-storage-tier-input") as HTMLInputElement | null;

    const setActive = (tier: string): void => {
        document.querySelectorAll<HTMLElement>(".cs-tier-btn").forEach((btn) => {
            btn.classList.toggle("cs-tier-btn--active", btn.getAttribute("data-tier") === tier);
        });
        if (input) {
            input.value = tier;
        }
    };

    document.querySelectorAll<HTMLElement>(".cs-tier-btn").forEach((btn) => {
        btn.addEventListener("click", () => {
            const tier = btn.getAttribute("data-tier");
            if (tier) {
                setActive(tier);
            }
        });
    });

    setActive(config.storage_tier);
    updateTierNativeLabels(config.active_provider);
}
