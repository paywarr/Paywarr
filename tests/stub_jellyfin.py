"""A stand-in for Jellyfin's and Emby's API, served by stub_server.py under
/jellyfin and /emby: the calls Paywarr's own invitations make (OwnClient).

From Jellyfin 10.10 and Emby 4.8's API: the key in X-Emby-Token (or
Authorization: MediaBrowser Token="..."), POST /Users/New ({Name, Password};
Emby takes no password there), /Users/{id}/Policy and /Password, a taken
name is 400. Emby lists a library's Guid next to its Id.
"""

from __future__ import annotations

import secrets

KEY = "jf-key"


def fresh() -> dict:
    return {
        "users": [{"Id": "admin0001", "Name": "owner", "Policy": {"IsAdministrator": True, "IsDisabled": False, "EnableAllFolders": True, "EnabledFolders": []}}],
        "folders": [{"Id": "f1111", "Guid": "g1111", "Name": "Movies"}, {"Id": "f2222", "Guid": "g2222", "Name": "Shows"}],
        "passwords": {},
    }


def handle(state: dict, kind: str, method: str, path: str, body: dict, headers, query: dict) -> tuple[int, object]:
    st = state[kind]
    state["requests"].append({"method": method, "path": kind + ":" + path, "body": body})
    if headers.get("X-Emby-Token") != KEY:
        return 401, {"error": "Unauthorized"}
    find = lambda uid: next((u for u in st["users"] if u["Id"] == uid), None)
    parts = path.strip("/").split("/")
    # ItemsController.GetResumeItems and TvShowsController.GetNextUp in Jellyfin 10.9 to 12.4: one named user, 404 for an unknown one.
    if method == "GET" and kind == "jellyfin" and path in ("/UserItems/Resume", "/Shows/NextUp"):
        if find(query.get("userId")) is None:
            return 404, {"title": "User not found"}
        items = st.get("resume" if path.endswith("Resume") else "next", {}).get(query["userId"], [])
        if isinstance(items, int):
            return items, {"title": "Watch list unavailable"}
        return 200, {"Items": items, "TotalRecordCount": 0, "StartIndex": 0}
    if method == "GET" and kind == "jellyfin" and path == "/Sessions":
        if st.get("sessions_status", 200) != 200:
            return st["sessions_status"], {"title": "Session information unavailable"}
        return 200, st.get("sessions", [])
    if method == "GET" and path == "/System/Info":
        if st.get("system_status", 200) != 200:
            return st["system_status"], {"title": "System information unavailable"}
        return 200, {"Id": "srv-" + kind, "ServerName": kind.title() + " at home", "Version": "10.10.3"}
    if method == "GET" and path == "/Library/MediaFolders":
        return 200, {"Items": [dict(f) if kind == "emby" else {k: v for k, v in f.items() if k != "Guid"} for f in st["folders"]]}
    if method == "GET" and path == "/Users":
        return 200, st["users"]
    if method == "POST" and path == "/Users/New":
        name = str(body.get("Name") or "")
        if any(u["Name"].lower() == name.lower() for u in st["users"]):
            return 400, {"title": "A user with the name '" + name + "' already exists."}
        user = {"Id": secrets.token_hex(8), "Name": name, "Policy": {"IsAdministrator": False, "IsDisabled": False, "EnableAllFolders": True, "EnabledFolders": []}}
        st["users"].append(user)
        if kind == "jellyfin":
            st["passwords"][user["Id"]] = body.get("Password")
        return 200, user
    if len(parts) >= 2 and parts[0] == "Users":
        user = find(parts[1])
        if user is None:
            return 404, {"title": "User not found"}
        if method == "GET" and len(parts) == 2:
            return 200, user
        if method == "DELETE" and len(parts) == 2:
            st["users"].remove(user)
            return 204, None
        if method == "POST" and parts[2:] == ["Policy"]:
            user["Policy"] = body
            return 204, None
        if method == "POST" and parts[2:] == ["Password"]:
            st["passwords"][user["Id"]] = body.get("NewPw")
            return 204, None
    return 404, {"title": "Not found"}
