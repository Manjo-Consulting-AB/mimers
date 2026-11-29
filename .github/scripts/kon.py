#!/usr/bin/env -S python3 -u
"""Agentkön. Se ko/huvud.py."""
import os
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))

from ko.huvud import main  # noqa: E402

if __name__ == "__main__":
    main(sys.argv[1:])
