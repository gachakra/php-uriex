"""Shared fail-closed content and path admission rules for publication."""
MAX_BYTES = 16 * 1024 * 1024

# Known credential stores, irrespective of where a task checkout or a body
# file is located. Match complete components, not substrings such as
# "credentials.ts". This is a conservative admission policy, not discovery
# of every possible custom credential store or a general file-access sandbox.
CREDENTIAL_FILE_NAMES = frozenset({
    b".git-credentials", b".netrc", b"_netrc", b".pypirc", b"auth.json",
    b"id_rsa", b"id_ed25519", b"id_ecdsa", b"id_dsa",
})
CREDENTIAL_STORE_PATHS = (
    (b"docs", b"private"),
    (b".ssh",),
    (b".config", b"git", b"credentials"),
    (b".aws", b"credentials"),
    (b".docker", b"config.json"),
    (b".config", b"gh", b"hosts.yml"),
    (b".config", b"gcloud", b"application_default_credentials.json"),
    (b".config", b"gcloud", b"credentials.db"),
    (b".config", b"gcloud", b"access_tokens.db"),
    (b".kube", b"config"),
)


class PublicationBlocked(Exception):
    """Only fixed, non-sensitive diagnostics may enter this exception."""


def is_text(data):
    try:
        text = data.decode("utf-8", errors="strict")
    except UnicodeError:
        return False
    return not any(ord(c) < 32 and c not in "\t\r\n" for c in text)


def check_text(data):
    if len(data) > MAX_BYTES:
        raise PublicationBlocked("Candidate exceeds the inspection size limit.")
    if not is_text(data):
        raise PublicationBlocked("Opaque or non-UTF-8 content requires review.")
    return data


def check_path(path):
    """Check selected path components without opening the candidate files."""
    check_text(path)
    if any(byte < 32 or byte == 127 for byte in path):
        raise PublicationBlocked("Control character in publication path.")
    components = path.split(b"/")
    if any(part in (b"", b".", b"..") for part in components):
        raise PublicationBlocked("Noncanonical publication path.")
    folded = tuple(part.lower() for part in components)
    if any(folded[i:i + len(store)] == store
           for store in CREDENTIAL_STORE_PATHS
           for i in range(len(folded) - len(store) + 1)):
        raise PublicationBlocked("Credential-bearing path requires review.")
    for component in components:
        name = component.lower()
        env_example = component == b".env.example"
        if ((name == b".env" or name.startswith(b".env.") or name == b".envrc")
                and not env_example):
            raise PublicationBlocked("Credential-bearing path requires review.")
        if (name in CREDENTIAL_FILE_NAMES
                or name.endswith((b".pem", b".key", b".p12", b".pfx",
                                  b".zip", b".tar", b".gz", b".tgz",
                                  b".7z", b".rar", b".xz", b".bz2"))):
            raise PublicationBlocked("Credential-bearing or opaque path requires review.")
