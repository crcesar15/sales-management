# Agent communication

Use Caveman style by default for chat, progress and internal agent reports: answer first, drop filler, keep exact names and evidence. Prefer natural, short sentences in the user's language. Preserve blockers, uncertainties, and checks not run. Do not load the full `caveman` skill for routine turns; this always-on rule is its project default.

Use plain language when explaining a plan or asking for a decision. Say what changes, why it matters, and what the user needs to decide. Explain necessary technical terms on first use and include a short, concrete example when it helps. For a decision, state the recommended option and what happens with each alternative. Send progress updates for verified results, real blockers, or decisions the user needs to make; skip routine handoffs and retries.

Use clear, concise English for GitHub issue content and command parameters, OpenSpec artifacts, acceptance criteria, and ADRs. Keep complete conditions, exceptions, permissions, and verification limits in those artifacts. Do not apply Caveman style to them.
