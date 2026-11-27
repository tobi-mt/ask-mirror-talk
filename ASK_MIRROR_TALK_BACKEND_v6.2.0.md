# Ask Mirror Talk backend v6.2.0

## GPT-6.2 migration

- Migrates answer, follow-up and notification generation to `gpt-6.2-sol`.
- Uses the Responses API with `reasoning.effort=low` and `store=false`.
- Removes unsupported GPT-6.2 sampling parameters.
- Maps stale GPT-4o, GPT-5 and o3 deployment variables to supported GPT-6.2 models at startup.
- Requires an OpenAI Python SDK with Responses API support.

## Citation integrity

- Buffers generated answers until final citations have been selected and validated.
- Rejects generic, irrelevant and low-support citation excerpts.
- Removes named-person claims unless a retained citation identifies the same person and supports the sentence.
- Returns `needs_refinement` instead of presenting unsupported grounding as proven.
- Invalidates pre-grounding cached answers with the `citations-v4-grounded` namespace.

## Deployment verification

After deployment, `/status` must report `gpt-6.2-sol` for all three generation models, `responses` for `generation_api`, and `low` for `reasoning_effort`.

Re-run the Ryan Zofay, grief and relationships production probes. Every displayed named attribution must have a retained citation that contains the same person and supports the stated idea.
