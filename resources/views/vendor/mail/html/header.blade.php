@props(['url'])

<tr>
    <td class="header" align="center" style="padding: 30px 0 22px; text-align: center;">
        <a href="{{ $url }}" style="display: inline-block; color: #3a362e; font-family: Georgia, 'Times New Roman', serif; font-size: 21px; font-weight: bold; letter-spacing: 0.02em; text-decoration: none;">
            {{ $slot }}
        </a>

        <table align="center" cellpadding="0" cellspacing="0" role="presentation" style="margin: 14px auto 0;">
            <tr>
                <td height="2" width="42" style="background-color: #a8872a; font-size: 1px; line-height: 1px;">&nbsp;</td>
            </tr>
        </table>
    </td>
</tr>