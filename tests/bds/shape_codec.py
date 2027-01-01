"""Decode BDS capture tokens, including multi-digit vine direction masks."""


def decode(shape):
    for token in shape.split("."):
        if not token:
            continue
        if len(token) >= 3 and token[-3] == "v" and token[-2:] in {"10", "11", "12", "13", "14", "15"}:
            coordinate, kind, axis = token[:-3], "v", token[-2:]
        else:
            coordinate, kind, axis = token[:-2], token[-2], token[-1]
        n = int(coordinate, 36)
        yield n % 37 - 18, n // 1369 - 8, n // 37 % 37 - 18, kind, axis
