# unMotion stable update feed

This feed offers [unMotion 0.5.5 stable](https://github.com/rtho782/unmotion/releases/tag/0.5.5), shown as **2026.12.15.01-0.5.5** in Plugins. It requires Unraid 7.3.2 or later. The installed update URL stays on `plugin-stable`.

[Installer](https://raw.githubusercontent.com/rtho782/unmotion/plugin-stable/unmotion.plg) · [User guide](https://github.com/rtho782/unmotion-community-apps) · [Upgrade precautions](https://github.com/rtho782/unmotion/blob/main/docs/PLUGIN-UPDATES.md)

Install through **Plugins → Install Plugin**, preserving the name `unmotion.plg`; use **Check for Updates** for existing installations. The descriptor downloads the SHA-256-pinned release TXZ and retains the verified package for cached boots.

Before upgrading, pause replication, finish active work and enable user shares on both hosts. Leave `/mnt/user/appdata/unmotion` free for automatic setup. unMotion refuses to adopt an unrecognised directory. Back up this folder and flash together. Do not downgrade after conversion. See [storage and recovery](https://github.com/rtho782/unmotion/blob/main/docs/APPDATA.md) and [lab results](https://github.com/rtho782/unmotion/blob/main/docs/QUALIFICATION-0.5.5.md).
