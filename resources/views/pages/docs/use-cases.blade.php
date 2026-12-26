<x-layout.docs title="Use cases and prompts">
    <article class="prose">
        <h1>Use cases and prompts</h1>

        <p>Use a <a href="/docs/ai">connected agent</a> with a project you can edit. The first two prompts work with the demo alone. For implementation and review, open the relevant codebase and substitute your project and requirement names.</p>

        <h2 id="demo">Turn a description into acceptance criteria</h2>

        <p>On the <a href="/app">Projects</a> page, choose <strong>Create demo project</strong> or select <strong>Lucia’s Restaurant</strong> from the Create project menu. The demo gives you your own editable copy of the specification.</p>

        <p>Under Orders, <em>Managers can cancel orders</em> requires confirmation. It starts without any acceptance criteria. Try this on your copy.</p>

        <pre><code>Read Lucia's Restaurant in Spectacular. Find “Managers can cancel orders” under Orders. Turn the existing confirmation rule into two acceptance criteria, one for confirming and one for dismissing the prompt. Save them unchecked. Reuse any matching criteria and leave the rest of the story intact.</code></pre>

        <h2 id="prototyping">Explore a change in scope</h2>

        <p>Waiters can take orders in the demo. Letting them request a cancellation is a new proposal.</p>

        <pre><code>In Lucia's Restaurant, draft “Waiters can request a cancellation” under Orders. Add an unknown asking who approves the request. Preserve the existing manager cancellation rule.</code></pre>

        <p>Suppose Lucia decides that only managers may approve requests.</p>

        <pre><code>In Lucia's Restaurant, resolve the approval question on the new draft. Only managers can approve. Add a criterion that a request leaves the order unchanged until a manager confirms cancellation. Keep this proposal in draft.</code></pre>

        <h2 id="example-prompts">Turn meeting notes into requirements</h2>

        <p>Paste the relevant part of a client conversation or attach your notes. A sentence like “Could waiters request a cancellation?” is easy to mistake for a decision.</p>

        <pre><code>Compare these notes with Restaurant Orders in Spectacular. Update existing requirements for decisions we explicitly agreed. Resolve matching unknowns with the answers from the meeting. Save new proposals as drafts and record conflicting statements as unknowns.

Keep the original references. Give me a list of changes by requirement and a short email draft with the questions I still need to ask.</code></pre>

        <h2 id="workflow">Implement a story and track the evidence</h2>

        <p>Use this with an agreed requirement in an active project. An agent can edit drafts as specification content. It should wait until you release them from draft before planning or implementing them.</p>

        <pre><code>Read Restaurant Orders in Spectacular and find “Managers can cancel orders”. Stop if it’s a draft or blocked. If a decision is missing, record an unknown and ask me.

Implement any missing behaviour and run tests for each criterion. Test both confirming and dismissing the prompt. Recheck the latest specification before updating progress. If the rule changed, flag the difference first.

Mark each demonstrated criterion ready in Spectacular. Show me the test or observation for each one and what remains untested. Leave verification to me.</code></pre>

        <p>When every criterion is ready, an open requirement becomes <strong>Implemented</strong>. Try it yourself. As a manager, dismiss the confirmation prompt and check that the order remains unchanged. Try again and confirm cancellation.</p>

        <p>After you’ve checked the work and accept it, choose <strong>Mark verified</strong> or explicitly ask the agent to record your decision.</p>

        <pre><code>I checked both cancellation cases and accept the result. Mark “Managers can cancel orders” verified in Restaurant Orders.</code></pre>

        <h2 id="drift">Catch an undocumented change</h2>

        <p>A branch might introduce a useful shortcut, a regression or a rule nobody discussed. Give the agent a way to record the discrepancy while you decide.</p>

        <pre><code>Compare this branch with its base and read the latest Restaurant Orders specification. Map each user-visible change to a requirement and its tests.

For behaviour missing from the spec, add a draft with the branch’s behaviour clearly labelled as observed. For contradictions, report the requirement reference, expected result and actual result. Preserve existing rules and verification. Skip refactors that change no observable behaviour.</code></pre>

        <p>Editing an existing requirement or its child items clears verification. If you find a regression, you can explicitly reopen the affected work.</p>

        <pre><code>I reproduced a bug where dismissing the prompt still cancels the order. Mark that criterion not ready in Restaurant Orders. Add a failing regression test, fix the bug and rerun the cancellation tests. Update readiness from the results and leave the requirement for me to verify again.</code></pre>

        <h2 id="rewrite">Carry the rules into a rewrite</h2>

        <p>Give the agent access to both versions. This works even when the old and new applications use different languages.</p>

        <pre><code>Use Restaurant Orders in Spectacular as the migration checklist. Compare the legacy ordering terminal and the replacement web app one user journey at a time. Start with sending orders to the kitchen.

Draft any missing business rules you can demonstrate in the old app. Record surprising behaviour as questions for me. For agreed, non-draft requirements, show which outcomes the new app already supports and which still need tests. Keep the comparison in chat so we don’t mix the two versions’ readiness.</code></pre>

        <h2 id="history">Explain a change to a client</h2>

        <pre><code>Read the Restaurant Orders revision history for this week. Group changes by what waiters, chefs and managers will notice. Separate proposals, agreed rules, implemented behaviour and human sign-off. Cite the requirement references and flag any decision whose reason is missing. Draft a client update here.</code></pre>

        <p>Revision history records specification edits. Check deployment records separately before telling a client that something is live.</p>

        <h2 id="public">Work from a public specification</h2>

        <p>Paste a <a href="/docs/sharing">public specification link</a> alongside this prompt. A contributor can use the published rules without edit access to the project.</p>

        <pre><code>Find the public Spectacular project from this URL and read its current specification. Match my proposed contribution to an agreed requirement. Identify missing tests and questions for the maintainer. Draft a pull request description here with links to the relevant rules.</code></pre>
    </article>

    <x-docs.next-link href="/docs/sharing">Share a specification</x-docs.next-link>
</x-layout.docs>
