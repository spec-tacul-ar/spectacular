<x-layout.docs title="Revision history">
    <article class="prose">
        <h1>Revision history</h1>

        <p>When a requirement changes halfway through a build, you can find out what changed, when and whose account made the edit. Spectacular records revisions across the project and flags changes made by an agent through MCP.</p>

        <h2 id="review">Review a decision</h2>

        <p>As a collaborator, use a <a href="/docs/ai">connected agent</a> to inspect the history of one requirement or the entire project. Give it a date or a requirement reference to narrow the search.</p>

        <pre><code>Read the current Orders feature in Lucia's Restaurant and its requirements. Compare the cancellation rule and its criteria with their revisions since Monday. Show the previous and current wording, when each change happened and which edits came through an agent. Cite any recorded reasons and flag those we don’t know.</code></pre>

        <p>A revision stores previous field values. To explain a change to an acceptance criterion, check that criterion’s history as well as the parent requirement. The project history brings edits to different items together.</p>

        <h2 id="changes">History or recent changes?</h2>

        <ul>
            <li><strong>Revision history</strong> helps you reconstruct the sequence of edits, including intermediate decisions. Use <code>project-get-history</code> or an individual item’s history tool.</li>
            <li><strong>Recent changes</strong> bring an agent’s saved copy up to date. Use <code>project-get-changes</code> with a <a href="/docs/ai#changes">checkpoint</a> from a previous read.</li>
        </ul>

        <p>History and recent changes require collaborator access. Public readers and followers can fetch the current specification again. Agents can read past revisions and make new edits with permission. They cannot rewrite history or roll back a project through MCP.</p>
    </article>

    <x-docs.next-link href="/docs/requirements#verification">Requirement verification</x-docs.next-link>
</x-layout.docs>
