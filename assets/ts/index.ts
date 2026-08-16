// Cloud for Storage — frontend entry point.

import { initProviderSwitcher } from "./provider_switcher";
import { initConnectionTester } from "./connection_tester";
import { initTierSelector } from "./tier_selector";

document.addEventListener("DOMContentLoaded", () => {
    initProviderSwitcher();
    initConnectionTester();
    initTierSelector();
});
