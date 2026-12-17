# Copilot instructions

## AI disclosure

When posting GitHub issue comments, pull request descriptions, discussions, or release notes, end the message with an AI disclosure that identifies Copilot and the model used:

`_Written with AI assistance (CoPilot, model: <model name>)._`

Do not hardcode a model name. Use the model explicitly selected by the user or explicitly identified for the current session by a reliable runtime source. When Copilot Auto is active and the concrete model is not reliably available, use `Auto (the model unfortunately cannot determine what model it is)` for the model name; do not guess or infer it. Keep the disclosure as the final line of the message.

When creating a commit, include the same disclosure in the commit body, followed by the required Copilot co-author trailer.
