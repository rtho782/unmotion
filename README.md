# unMotion stable update feed

This feed offers [unMotion 0.5.3 stable](https://github.com/rtho782/unmotion/releases/tag/0.5.3), shown as **2026.12.07.01-0.5.3** in Plugins. It requires Unraid 7.3.2 or later. The installed update URL stays on `plugin-stable`.

[Installer](https://raw.githubusercontent.com/rtho782/unmotion/plugin-stable/unmotion.plg) · [User guide](https://github.com/rtho782/unmotion-community-apps) · [Upgrade precautions](https://github.com/rtho782/unmotion/blob/main/docs/PLUGIN-UPDATES.md)

Install through **Plugins → Install Plugin**, preserving the name `unmotion.plg`; use **Check for Updates** for existing installations. The descriptor downloads the SHA-256-pinned release TXZ and retains the verified package for cached boots.

0.5.3 adds native full-copy writeback, reviewed destination CPU placement, verified read-only ISO matching/mapping/copy or explicit ejection, the numeric OVMF setting and configurable transfer deadlines. Live moves require matching peers, a supported active CPU and virtualization stack, verified start fencing, and explicitly enabled administrator-equivalent native trust. See [requirements](https://github.com/rtho782/unmotion/blob/main/docs/LIVE-MIGRATION-BETA.md) and [qualification](https://github.com/rtho782/unmotion/blob/main/docs/QUALIFICATION-0.5.3.md).
