<?php

namespace App\File\App\Defaults;

class Dockerfile
{
    public const string STARTUP_SCRIPT = '# Add startup script
COPY start.sh /start.sh
RUN chmod +x /start.sh';
    public const string ALLOW_USER_ENV = '# gomplate for destruct variables
COPY --from=hairyhenderson/gomplate:stable /gomplate /bin/gomplate';
    public const string NEED_RUN_SH = '# Add wrapper script
COPY run.sh /run.sh
RUN chmod +x /run.sh
COPY original_entrypoint /run/original_entrypoint
COPY original_cmd /run/original_cmd
ENTRYPOINT ["/run.sh"]
CMD []';
    // Eindeutige Zeilen der Blöcke oben – daran werden auch Dockerfiles älterer Converter-Versionen erkannt
    public const string STARTUP_SCRIPT_MARKER = 'COPY start.sh /start.sh';
    public const string ALLOW_USER_ENV_MARKER = 'COPY --from=hairyhenderson/gomplate';
    public const string NEED_RUN_SH_MARKER = 'ENTRYPOINT ["/run.sh"]';
    public const string DEFAULT_TAG = 'latest';
    public const string DEFAULT_IMAGE = 'alpine';
    public const string IMAGE_TAG = 'latest';

    public const array ARCHITECTURES_SUPPORTED_LONGTERM = [
        'aarch64',
        'arm64',
        'amd64',
    ];

    // Nur was Home Assistant noch unterstützt (Supervisor ARCH_ALL); armhf, armv7 und i386 sind dort veraltet.
    // arm64 ist der Docker-Name für aarch64 und wird umbenannt
    public const array ARCHITECTURES = [
        'aarch64',
        'arm64',
        'amd64',
    ];
}