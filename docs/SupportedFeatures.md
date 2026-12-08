# Repository
## configuration

| Key | Required | Description | Supported       |
| --- | -------- | ----------- |-----------------|
| `name` | yes | Name of the repository | ✅ UI + Settings |
| `url` | no | Homepage of the repository. Here you can explain the various apps.| ✅ UI + Settings |
| `maintainer` | no | Contact info of the maintainer.| ✅ UI + Settings |

Without a valid `repository.yaml` (`name` is required) Home Assistant does not load the repository. The converter creates one with default values (`name: My HAOS App Repository`, `maintainer: HAOS App Converter`) when the first app is generated or uploaded and none exists yet. The file is only written when something changes; the key order of an existing file is kept.

Converter-specific settings (not read by Home Assistant) are stored in `.converter.json` in the data directory:

| Setting | Values | Description |
| --- | --- | --- |
| Folder mapping names (`map_type_names`) | `legacy` (default), `app` | Which `map` type names are written when an app is saved, see `map` below. |


# App
Reference: [Home Assistant app configuration](https://contributors.home-assistant.io/apps/reference/configuration/). Home Assistant skips apps with an invalid configuration.

## Required configuration options

| Key | Type | Description | Supported |
| --- | ---- | ----------- | --------- |
| `name` | string | The name of the app. | ✅ UI + Generator |
| `version` | string | Version of the app. If you are using a docker image with the `image` option, this needs to match the tag of the image that will be used. | ✅ UI + Generator |
| `slug` | string | Slug of the app. This needs to be unique in the scope of the repository that the app is published in and URI friendly. | ✅ UI + Generator (Auto) |
| `description` | string | Description of the app. | ✅ UI + Generator |
| `arch` | list | A list of supported architectures: `aarch64` and `amd64`. The deprecated values `armhf`, `armv7` and `i386` are still accepted, with a warning. | ✅ Generator (Auto-detected via `crane`, only `aarch64` and `amd64`; Docker's `arm64` is written as `aarch64`. A new app is not created if no supported architecture can be determined, an existing app keeps its list if `crane` fails. Saving an existing app drops the deprecated values, unless no supported one would be left) |

## Optional configuration options

| Key | Type | Default | Description | Supported |
| --- | ---- | -------- | ----------- | --------- |
| `machine` | list | | Default is support of all machine types. You can configure the app to only run on specific machines. You can use `!` before a machine type to negate it. | ❌ No |
| `url` | url | | Homepage of the app. Here you can explain the app and options. | ✅ UI + Generator |
| `startup` | string | `application` | `initialize` will start the app on setup of Home Assistant. `system` is for things like databases and not dependent on other things. `services` will start before Home Assistant, while `application` is started afterwards. Finally `once` is for applications that don't run as a daemon. | ⚠️ Fixed to `application` |
| `webui` | string | | A URL for the web interface of this app. Like `http://[HOST]:[PORT:2839]/dashboard`, the port needs the internal port, which will be replaced with the effective port. It is also possible to bind the protocol part to a configuration option with: `[PROTO:option_name]://[HOST]:[PORT:2839]/dashboard` and it's looked up if it is `true` and it's going to `https`. | ✅ UI + Generator |
| `boot` | string | `auto` | `auto` start at boot is controlled by the system and `manual` configures the app to only be started manually. If the app should never be started at boot automatically, use `manual_only` to prevent users from changing it. | ⚠️ Not in the UI (new apps: `auto`). Existing values are kept; `auto`, `manual` and `manual_only` via API/upload. The invalid value `disabled` of older converter versions is written as `manual_only`. |
| `ports` | dict | | Network ports to expose from the container. Format is `"container-port/type": host-port`. If the host port is `null` then the mapping is disabled. | ✅ UI + Generator |
| `ports_description` | dict | | Network ports description mapping. Format is `"container-port/type": "description of this port"`. Alternatively use Port description translations. | ✅ UI + Generator |
| `host_network` | bool | `false` | If `true`, the app runs on the host network. | ✅ UI + Generator (Feature Flag) |
| `host_ipc` | bool | `false` | Allow the IPC namespace to be shared with others. | ✅ UI + Generator (Feature Flag) |
| `host_dbus` | bool | `false` | Map the host D-Bus service into the app. | ✅ UI + Generator (Feature Flag) |
| `host_pid` | bool | `false` | Allow the container to run on the host PID namespace. Works only for not protected apps. **Warning:** Does not work with S6 Overlay. If need this to be `true` and you use the normal app base image you disable S6 by overriding `/init`. Or use an alternate base image. | ✅ UI + Generator (Feature Flag) |
| `host_uts` | bool | `false` | Use the hosts UTS namespace. | ✅ UI + Generator (Feature Flag) |
| `devices` | list | | Device list to map into the app. Format is: `<path_on_host>`. E.g., `/dev/ttyAMA0` | ❌ No |
| `homeassistant` | string | | Pin a minimum required Home Assistant Core version for the app. Value is a version string like `2022.10.5`. | ❌ No |
| `hassio_role` | str | `default` | Role-based access to Supervisor API. Available: `default`, `homeassistant`, `backup`, `manager` or `admin`. Only has an effect together with `hassio_api: true`. | ✅ UI + Generator (selectable next to `hassio_api`; written only with `hassio_api: true`, because without it the role grants nothing but `manager`/`admin` still lower the rating; `default` is not written; unknown values are rejected) |
| `hassio_api` | bool | `false` | This app can access the Supervisor's REST API. Use `http://supervisor`. | ✅ UI + Generator (Feature Flag) |
| `homeassistant_api` | bool | `false` | This app can access the Home Assistant REST API proxy. Use `http://supervisor/core/api`. | ✅ UI + Generator (Feature Flag) |
| `docker_api` | bool | `false` | Allow read-only access to the Docker API for the app. Works only for not protected apps. | ✅ UI + Generator (Feature Flag) |
| `privileged` | list | | Privilege for access to hardware/system. Available access: `BPF`, `CHECKPOINT_RESTORE`, `DAC_READ_SEARCH`, `IPC_LOCK`, `NET_ADMIN`, `NET_RAW`, `PERFMON`, `SYS_ADMIN`, `SYS_MODULE`, `SYS_NICE`, `SYS_PTRACE`, `SYS_RAWIO`, `SYS_RESOURCE` or `SYS_TIME`. | ✅ UI + Generator (Feature Flag) |
| `full_access` | bool | `false` | Give full access to hardware like the privileged mode in Docker. Works only for not protected apps. Consider using other app options instead of this, like `devices`. If you enable this option, don't add `devices`, `uart`, `usb` or `gpio` as this is not needed. | ✅ UI + Generator (Feature Flag) |
| `apparmor` | bool | `true` | Enable or disable AppArmor support. A custom profile is the file `apparmor.txt` in the app folder. | ✅ UI + Generator (switch on by default; off writes `apparmor: false`, on leaves the key out). The Supervisor accepts only true/false (`vol.Boolean`); older converter versions wrote a profile name, which made the app invalid – saving the app repairs it |
| `map` | list | | List of Home Assistant directory types to bind mount into your container. Each entry has a `type`, optionally `read_only` (default `true`) and `path` (the mount point in the container). If used, the path must not be empty, not `/` and not the same as the path of another entry. The `data` directory is always mounted read and write. See [Folder mappings](#folder-mappings-map) below. | ✅ UI + Generator |
| `environment` | dict | | A dictionary of environment variables to run the app with. | ✅ UI + Generator |
| `audio` | bool | `false` | Mark this app to use the internal audio system. We map a working PulseAudio setup into the container. If your application does not support PulseAudio, you may need to install: Alpine Linux `alsa-plugins-pulse` or Debian/Ubuntu `libasound2-plugins`. | ✅ UI + Generator (Feature Flag) |
| `video` | bool | `false` | Mark this app to use the internal video system. All available devices will be mapped into the app. | ✅ UI + Generator (Feature Flag) |
| `gpio` | bool | `false` | If this is set to `true`, `/sys/class/gpio` will map into the app for access to the GPIO interface from the kernel. Some libraries also need  `/dev/mem` and `SYS_RAWIO` for read/write access to this device. On systems with AppArmor enabled, you need to disable AppArmor or provide your own profile for the app, which is better for security. | ✅ UI + Generator (Feature Flag) |
| `usb` | bool | `false` | If this is set to `true`, it would map the raw USB access `/dev/bus/usb` into the app with plug&play support. | ✅ UI + Generator (Feature Flag) |
| `uart` | bool | `false` | Default `false`. Auto mapping all UART/serial devices from the host into the app. | ✅ UI + Generator (Feature Flag) |
| `udev` | bool | `false` | Default `false`. Setting this to `true` gets the host udev database read-only mounted into the app. | ✅ UI + Generator (Feature Flag) |
| `devicetree` | bool | `false` | If this is set to `true`, `/device-tree` will map into the app. | ✅ UI + Generator (Feature Flag) |
| `kernel_modules` | bool | `false` | Map host kernel modules and config into the app (readonly) and give you `SYS_MODULE` permission. | ✅ UI + Generator (Feature Flag) |
| `stdin` | bool | `false` | If enabled, you can use the STDIN with Home Assistant API. | ✅ UI + Generator (Feature Flag) |
| `legacy` | bool | `false` | If the Docker image has no `hass.io` labels, you can enable the legacy mode to use the config data. | ✅ UI + Generator (Feature Flag) |
| `options` | dict | | Default options value of the app. | ✅ UI + Generator (for user env) |
| `schema` | dict | | Schema for options value of the app. It can be `false` to disable schema validation and options. | ✅ UI + Generator (for user env) |
| `image` | string | | For use with Docker Hub and other container registries. This should be set to the name of the image only (E.g, `ghcr.io/home-assistant/{arch}-addon-example`). If you use this option, set the active docker tag using the `version` option. | ✅ UI + Generator |
| `codenotary` | string | | Deprecated in the Supervisor. Was used for Codenotary CAS image verification. | ❌ No |
| `timeout` | integer | 10 | Default 10 (seconds). The timeout to wait until the Docker daemon is done or will be killed. | ✅ UI + Generator |
| `tmpfs` | bool | `false` | If this is set to `true`, the containers `/tmp` uses tmpfs, a memory file system. | ✅ UI + Generator |
| `discovery` | list | | A list of services that this app provides for Home Assistant. | ✅ Generator: `mcp` via the switch *MCP server* (see below); other services of an existing app are kept. Older versions wrote `discovery: true`, which is invalid and removed when saving |
| `services` | list | | A list of services that will be provided or consumed with this app. Format is `service`:`function` and functions are: `provide` (this app can provide this service), `want` (this app can use this service) or `need` (this app needs this service to work correctly). | ❌ No |
| `auth_api` | bool | `false` | Allow access to Home Assistant user backend. | ✅ UI + Generator (Feature Flag) |
| `ingress` | bool | `false` | Enable the ingress feature for the app. | ✅ UI + Generator |
| `ingress_port` | integer | `8099` | For apps that run on the host network, you can use `0` and read the port later via the API. | ✅ UI + Generator |
| `ingress_entry` | string | `/` | Modify the URL entry point. | ✅ UI + Generator |
| `ingress_stream` | bool | `false` | When enabled, requests to the app are streamed | ✅ UI + Generator |
| `panel_icon` | string | `mdi:puzzle` | [MDI icon](https://materialdesignicons.com/) for the menu panel integration. | ✅ UI + Generator |
| `panel_title` | string | | Defaults to the app name, but can be modified with this option. | ✅ UI + Generator |
| `panel_admin` | bool | `true` | Make the menu entry only available to users in the admin group. | ✅ UI + Generator |
| `backup` | string | `hot` | `hot` or `cold`. If `cold`, the supervisor turns the app off before taking a backup (the `pre/post` options are ignored when `cold` is used). Backups cannot be turned off. | ✅ UI + Generator (`hot` preselected. The former option "Disabled" only omitted the key, so Home Assistant used `hot` anyway; it was removed. `disabled` sent via API still omits the key.) |
| `backup_pre` | string | | Command to execute in the context of the app before the backup is taken. | ❌ No |
| `backup_post` | string | | Command to execute in the context of the app after the backup was taken. | ❌ No |
| `backup_exclude` | list | | List of files/paths (with glob support) that are excluded from backups. | ❌ No |
| `advanced` | bool | `false` | Deprecated: ignored by the Supervisor since 2026.03.0, which logs a warning. Was used to show the app only in "Advanced" mode. | ❌ No (removed from the UI; an existing value is dropped when saving) |
| `stage` | string | `stable` | Flag app with follow attribute: `stable`, `experimental` or `deprecated`. Apps set to `experimental` or `deprecated` will not show up in the store unless the user enables advanced mode. | ❌ No |
| `init` | bool | `true` | Set this to `false` to disable the Docker default system init. Use this if the image has its own init system (Like [s6-overlay](https://github.com/just-containers/s6-overlay)). *Note: Starting in V3 of S6 setting this to `false` is required or the addon won't start, see [here](https://developers.home-assistant.io/blog/2022/05/12/s6-overlay-base-images) for more information.* | ❌ No (Default: `true`) |
| `watchdog` | string | | A URL for monitoring the app health. Like `http://[HOST]:[PORT:2839]/dashboard`, the port needs the internal port, which will be replaced with the effective port. It is also possible to bind the protocol part to a configuration option with: `[PROTO:option_name]://[HOST]:[PORT:2839]/dashboard` and it's looked up if it is `true` and it's going to `https`. For simple TCP port monitoring you can use `tcp://[HOST]:[PORT:80]`. It works for apps on the host or internal network. | ✅ UI + Generator |
| `realtime` | bool | `false` | Give app access to host schedule including `SYS_NICE` for change execution time/priority. | ✅ UI + Generator (Feature Flag) |
| `journald` | bool | `false` | If set to `true`, the host's system journal will be mapped read-only into the app. Most of the time the journal will be in `/var/log/journal` however on some hosts you will find it in `/run/log/journal`. Apps relying on this capability should check if the directory `/var/log/journal` is populated and fallback on `/run/log/journal` if not. | ✅ UI + Generator (Feature Flag) |
| `breaking_versions` | list | | List of breaking versions of the addon. A manual update will always be required if the update is to a breaking version or would cross a breaking version, even if users have auto-update enabled for the addon. | ❌ No |
| `ulimits` | dict | | Dictionary of resource limit (ulimit) settings for the app container. Each limit can be either a plain integer value or a dictionary with the keys `soft` and `hard`, each taking a plain integer for fine-grained control. Individual values must not be larger than the host's hard limit (inspectable by `ulimit -Ha`; e.g. 524288 in case of the `nofile` limit in the Home Assistant Operating System). | ❌ No |

## Folder mappings (`map`)

| Type | Mount point (without `path`) | Note |
| --- | --- | --- |
| `homeassistant_config` | `/homeassistant` | Configuration folder of Home Assistant |
| `app_config` | `/config` | Public configuration folder of this app. Supervisor 2026.07.1 or newer. |
| `addon_config` | `/config` | Old name of `app_config`, still accepted (with a warning in newer Supervisors) |
| `all_app_configs` | `/app_configs` | Public configuration folders of all apps. Supervisor 2026.07.1 or newer. |
| `all_addon_configs` | `/addon_configs` | Old name of `all_app_configs` – note the different mount point |
| `local_apps` | `/local_apps` | Local apps folder. Supervisor 2026.07.1 or newer. |
| `addons` | `/addons` | Old name of `local_apps` – note the different mount point |
| `ssl` | `/ssl` | Certificates |
| `share` | `/share` | Files shared between Home Assistant and apps |
| `media` | `/media` | Media files |
| `backup` | `/backup` | Backups |
| `data` | `/data` | Private data of this app, always read and write |

How the converter handles mappings:
- **Names:** the setting *Folder mapping names* decides which names are written when an app is saved via the form: `legacy` (`addon_config`, `addons`, `all_addon_configs`; works on every Supervisor) or `app` (`app_config`, `local_apps`, `all_app_configs`; Supervisor 2026.07.1 or newer – older Supervisors reject the app). The mount point inside the container stays the same: if it differs from the default of the written name, `path` is set (e.g. `addons` → `local_apps` with `path: /addons`).
- **Legacy `config`:** the old type `config` mounts the Home Assistant configuration at `/config`. The converter shows and saves it as `homeassistant_config` with `path: /config`, so the mount point does not change.
- **Short form:** entries like `share:rw` or `ssl` (read-only) are understood and saved in the full form.
- **Validation:** `path: /` and the same path used twice are rejected with a message; Home Assistant would skip the app.
- **AppArmor:** a custom profile (switch *Custom AppArmor Profile*, kept as `apparmor_profile` in `metadata.json`) is written as `apparmor.txt`; without it the converter removes a leftover file, because the Supervisor loads that file as the app's profile whenever it exists and renames the profile to the app's slug. The profile follows Docker's default profile: the image's programs and files, network and signals are allowed (the converter does not know an image's paths – a list of allowed paths stopped images from starting), writing to `/proc/sys`, `mount`, `kcore`, `sysrq` and firmware are denied; with GPIO, device tree, udev or kernel modules `/sys` stays writable. Mount points need no rules: Docker mounts read-only folders read-only. The gain over the default profile is small; the security rating rises by 1.

## MCP server of an app

Some images run an MCP server (Model Context Protocol), for example n8n. With the switch *MCP server* (port, path, optional token variable) the converter writes `discovery: [mcp]` and the variables `HAOS_CONVERTER_MCP_PORT`, `HAOS_CONVERTER_MCP_PATH` and `HAOS_CONVERTER_MCP_TOKEN_VAR`, and switches on quirks mode.

At startup `run.sh` waits until the port answers and then sends the Supervisor discovery `mcp` with `{"url": "http://<app hostname>:<port><path>"}`, plus `"token"` from the named environment variable or option. Home Assistant's *Model Context Protocol Client* integration shows the app as discovered; after confirming, its tools appear as an own set under Settings → System → AI (like the ESPHome Device Builder, which uses the same discovery). This mechanism comes from the Home Assistant source and is not documented for app developers yet.

## Security rating

The app list shows the rating Home Assistant will show, computed like the Supervisor (`rating_security`), see [Security rating](https://contributors.home-assistant.io/apps/reference/security-rating/). Scale 1 to 8, every app starts at 5, the result is kept between 1 and 8.

| Condition | Change |
| --- | --- |
| Custom AppArmor profile (`apparmor.txt`) | +1 (in Home Assistant only after installation) |
| `apparmor: false` | -1 |
| `ingress: true` | +2 |
| No ingress, no host network and no mapped host port (`null` does not count) | +2 |
| No ingress, but `auth_api: true` (and a host network or a mapped port) | +1 |
| `BPF`, `CHECKPOINT_RESTORE`, `DAC_READ_SEARCH`, `NET_ADMIN`, `NET_RAW`, `PERFMON`, `SYS_ADMIN`, `SYS_MODULE`, `SYS_PTRACE` or `SYS_RAWIO` in `privileged`, or `kernel_modules: true` | -1, once |
| `hassio_role: manager` / `admin` | -1 / -2 |
| `host_network: true` | -1 |
| `host_pid: true` | -2 |
| `host_uts: true` together with `SYS_ADMIN` | -1 |
| `docker_api: true` or `full_access: true` | always 1 |

Only one of the ingress, no-exposure and `auth_api` bonuses counts, in that order.
