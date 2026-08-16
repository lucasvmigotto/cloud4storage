// Cloud for Storage — connection tester logic.

import type { Cloud4StorageConfig } from "./tier_selector";

interface TestResult {
    success: boolean;
    message?: string;
}

function getConfig(): Cloud4StorageConfig {
    return window.__CLOUD4STORAGE_CONFIG__ ?? {
        tiers: {},
        active_provider: "aws",
        storage_tier: "hot",
    };
}

/**
 * Bind the "Test connection" buttons: fire an XHR to ajax/test_connection.php
 * and render the result into the corresponding status badge.
 */
export function initConnectionTester(): void {
    const config = getConfig();
    const baseUrl = (config.base_url ?? "").replace(/\/+$/, "");

    document.querySelectorAll<HTMLButtonElement>(".cs-test-btn").forEach((btn) => {
        btn.addEventListener("click", () => {
            void runTest(btn, baseUrl);
        });
    });
}

async function runTest(btn: HTMLButtonElement, baseUrl: string): Promise<void> {
    const provider = btn.getAttribute("data-provider") ?? "";
    const status = document.querySelector<HTMLElement>(
        `.cs-status[data-status="${provider}"]`,
    );
    const form = btn.closest("form");

    const setStatus = (state: string, text: string): void => {
        if (!status) {
            return;
        }
        status.className = `cs-status cs-status--${state}`;
        status.textContent = text;
    };

    const csrf =
        form?.querySelector<HTMLInputElement>('input[name="_glpi_csrf_token"]')?.value ?? "";

    setStatus("loading", "");
    btn.disabled = true;

    try {
        const body = new URLSearchParams();
        body.set("provider", provider);
        body.set("_glpi_csrf_token", csrf);

        if (form) {
            const data = new FormData(form);
            data.forEach((value, key) => {
                if (typeof value === "string") {
                    body.set(key, value);
                }
            });
        }

        const response = await fetch(`${baseUrl}/ajax/test_connection.php`, {
            method: "POST",
            headers: { "Content-Type": "application/x-www-form-urlencoded" },
            body: body.toString(),
        });

        const result = (await response.json()) as TestResult;
        setStatus(result.success ? "ok" : "error", result.message ?? "");
    } catch (e) {
        const message = e instanceof Error ? e.message : "Connection test failed";
        setStatus("error", message);
    } finally {
        btn.disabled = false;
    }
}
